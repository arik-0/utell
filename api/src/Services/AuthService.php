<?php
require_once __DIR__ . '/../Repositories/UsuarioRepository.php';
require_once __DIR__ . '/../Repositories/AuditoriaRepository.php';
require_once __DIR__ . '/../Repositories/InstitucionRepository.php';
require_once __DIR__ . '/SeguridadService.php';
require_once __DIR__ . '/JWTService.php';
require_once __DIR__ . '/MailService.php';

class AuthService {
    private static $instance = null;
    private UsuarioRepository $usuarioRepo;

    private function __construct() {
        $this->usuarioRepo = new UsuarioRepository();
    }

    private function __clone() {}

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Verifica una contraseña contra el valor almacenado:
     * - Soporta hashes bcrypt/argon2 vía password_verify().
     * - Si el registro legado carecía de algoritmo de hash, valida en tiempo constante
     *   e indica que debe migrarse a bcrypt.
     */
    private function verificarCredencial(string $passwordPlano, string $passwordGuardado, bool &$requiereRehash): bool {
        $requiereRehash = false;
        if ($passwordGuardado === '') {
            return false;
        }

        $info = password_get_info($passwordGuardado);
        if (!empty($info['algo'])) {
            $ok = password_verify($passwordPlano, $passwordGuardado);
            if ($ok && password_needs_rehash($passwordGuardado, PASSWORD_DEFAULT)) {
                $requiereRehash = true;
            }
            return $ok;
        }

        // Migración transparente solo si la columna guardaba texto plano legado
        if (hash_equals($passwordGuardado, $passwordPlano)) {
            $requiereRehash = true;
            return true;
        }

        return false;
    }

    private function enriquecerSesionUsuario(object $user): object {
        $seg      = SeguridadService::getInstance();
        $idUsr    = (int)$user->idUsuario;
        $permisos = $seg->obtenerPermisosUsuario($idUsr);

        // Recargar por si asegurarTablasRbac() actualizó rol/perfil inicial en el primer login
        $actualizado = $this->usuarioRepo->buscarPorIdRaw($idUsr);
        if ($actualizado) {
            $user = $actualizado;
        }

        $esDueno        = $seg->esUsuarioDueno($idUsr);
        $user->permisos = $permisos;
        $user->grupos   = $seg->obtenerGruposUsuario($idUsr);
        $user->esDueno  = $esDueno;
        $user->token    = JWTService::generarToken([
            'idUsuario'  => $idUsr,
            'email'      => $user->email,
            'tipoPerfil' => $user->tipoPerfil ?? 'Estudiante',
            'idRol'      => (int)($user->idRol ?? 2),
            'nombreRol'  => $esDueno ? 'Dueño' : ($user->tipoPerfil ?? 'Estudiante'),
        ]);
        unset($user->password);
        return $user;
    }

    // Classic email/password login
    public function login(string $email, string $password) {
        $auditoria = new AuditoriaRepository();

        // Asegurar cuentas institucionales de evaluación solo si aún no existen en la base
        $emailNorm = strtolower(trim($email));
        if (in_array($emailNorm, ['admin@uai.edu.ar', 'rectorado@uai.edu.ar', 'docente@uai.edu.ar'], true) && !$this->usuarioRepo->existeEmail($emailNorm)) {
            $this->usuarioRepo->asegurarCuentasInstitucionalesEvaluacion();
        }

        $user = $this->usuarioRepo->buscarPorEmailRaw($email);

        if ($user) {
            if (isset($user->estadoCuenta)) {
                if ($user->estadoCuenta === 'bloqueado') {
                    throw new DomainException('Cuenta bloqueada. Contacta al administrador.');
                }
                if ($user->estadoCuenta === 'inactivo') {
                    throw new DomainException('Esta cuenta se encuentra inactiva.');
                }
            }

            $requiereRehash = false;
            if ($this->verificarCredencial($password, (string)$user->password, $requiereRehash)) {
                if (isset($user->emailVerificado) && (int)$user->emailVerificado === 0) {
                    throw new DomainException('EMAIL_NO_VERIFICADO|Tu cuenta aún no fue confirmada. Ingresa el código enviado a tu correo electrónico.');
                }

                if ($requiereRehash) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $this->usuarioRepo->actualizarPasswordHash((int)$user->idUsuario, $newHash);
                }

                $user = $this->enriquecerSesionUsuario($user);
                $auditoria->registrar((int)$user->idUsuario, 'LOGIN', "Inicio de sesión exitoso ({$user->email})", 'usuarios');

                return [$user];
            }
        }

        // Si no está en usuarios, verificar si es una cuenta institucional directa en 'universidades'
        $uni = $this->usuarioRepo->buscarUniversidadPorEmail($email);
        if ($uni) {
            $requiereRehash = false;
            if ($this->verificarCredencial($password, (string)$uni->password, $requiereRehash)) {
                if ($requiereRehash) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $this->usuarioRepo->actualizarPasswordHashUniversidad((int)$uni->idUniversidad, $newHash);
                }

                $uniUser = (object)[
                    'idUsuario'  => (int)$uni->idUniversidad,
                    'nombre'     => $uni->nombre,
                    'apellido'   => '(Institución)',
                    'email'      => $uni->email,
                    'tipoPerfil' => 'Universidad',
                    'nombreRol'  => 'Institución',
                    'idRol'      => 6,
                    'fotoPerfil' => 'https://images.unsplash.com/photo-1562774053-701939374585?w=200&auto=format&fit=crop&q=80',
                    'token'      => JWTService::generarToken([
                        'idUsuario'  => (int)$uni->idUniversidad,
                        'email'      => $uni->email,
                        'tipoPerfil' => 'Universidad',
                        'idRol'      => 6,
                    ]),
                    'permisos'   => ['POST_CREATE', 'POST_REPLY', 'SEND_DIRECT_MESSAGE', 'VIEW_INSTITUTION_METRICS', 'OFFICIAL_BADGE'],
                ];
                $auditoria->registrar(null, 'LOGIN_INSTITUCION', "Inicio de sesión institucional ({$uni->email})", 'universidades');
                return [$uniUser];
            }
        }

        return false;
    }

    // Google OAuth: find existing user by email, or auto-create
    public function loginOrCreateGoogle(
        string $email,
        string $fullName,
        string $nombre,
        string $apellido,
        string $fotoPerfil
    ) {
        $auditoria = new AuditoriaRepository();
        $user      = $this->usuarioRepo->buscarPorEmailRaw($email);

        if ($user) {
            if (isset($user->estadoCuenta) && in_array($user->estadoCuenta, ['bloqueado', 'inactivo'], true)) {
                throw new DomainException('Esta cuenta no se encuentra habilitada para iniciar sesión.');
            }
            if (isset($user->emailVerificado) && (int)$user->emailVerificado === 0) {
                $this->usuarioRepo->marcarEmailVerificado((int)$user->idUsuario);
            }
            $user = $this->enriquecerSesionUsuario($user);
            $auditoria->registrar((int)$user->idUsuario, 'LOGIN_GOOGLE', "Inicio de sesión OAuth ({$user->email})", 'usuarios');
            return [$user];
        }

        $randomPass  = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $nombreFinal = $nombre ?: explode(' ', $fullName)[0];
        $apellFinal  = $apellido ?: (strpos($fullName, ' ') !== false ? substr($fullName, strpos($fullName, ' ') + 1) : '');
        $idCiudad    = $this->usuarioRepo->obtenerCiudadPredeterminada();

        $newId = $this->usuarioRepo->registrarUsuarioConInscripcionYGrupo([
            'nombre'        => $nombreFinal,
            'apellido'      => $apellFinal,
            'fNac'          => '2000-01-01',
            'email'         => $email,
            'passwordHash'  => $randomPass,
            'fotoPerfil'    => $fotoPerfil,
            'celular'       => '',
            'tipoPerfil'    => 'Estudiante',
            'descripcion'   => '',
            'trayectoria'   => '',
            'idCiudad'      => $idCiudad,
            'idUniversidad' => null,
            'idCarrera'     => null,
            'idRol'         => 2,
        ], 3);

        $this->usuarioRepo->marcarEmailVerificado($newId);
        $user = $this->usuarioRepo->buscarPorIdRaw($newId);
        $user = $this->enriquecerSesionUsuario($user);
        $auditoria->registrar($newId, 'REGISTRO_GOOGLE', "Alta OAuth ({$email})", 'usuarios');
        return [$user];
    }

    private function despacharCodigoVerificacion(int $idUsuario, string $email, string $nombre, string $tipoPerfil): array {
        $codigo   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expira   = date('Y-m-d H:i:s', time() + 86400);
        $tokenJwt = JWTService::generarToken([
            'accion'    => 'verificar_email',
            'idUsuario' => $idUsuario,
            'email'     => $email,
        ], 86400);

        $this->usuarioRepo->guardarCodigoVerificacion($idUsuario, $codigo, $expira);

        $resMail = MailService::getInstance()->enviarConfirmacionRegistro(
            $email,
            $nombre,
            $codigo,
            $tokenJwt,
            $tipoPerfil
        );

        return [
            'codigo'  => $codigo,
            'resMail' => $resMail,
        ];
    }

    // Classic registration (+ institutional onboarding + email confirmation)
    public function registro(array $datos): array {
        $email = trim((string)($datos['email'] ?? ''));
        if ($this->usuarioRepo->existeEmail($email)) {
            throw new DomainException('Ya existe una cuenta registrada con ese correo electrónico.');
        }

        $idCiudad = $this->usuarioRepo->resolverCiudadPorNombre(
            $datos['pais']      ?? 'Argentina',
            $datos['provincia'] ?? 'Santa Fe',
            $datos['ciudad']    ?? 'Rosario'
        );

        $idUni = !empty($datos['idUniversidad']) && is_numeric($datos['idUniversidad'])
            ? (int)$datos['idUniversidad']
            : null;
        $idCar = !empty($datos['idCarrera']) && is_numeric($datos['idCarrera'])
            ? (int)$datos['idCarrera']
            : null;

        $tipoPerfil = trim((string)($datos['tipoPerfil'] ?? 'Estudiante'));
        $perfilesPublicos = ['Aspirante', 'Postulante', 'Estudiante', 'Graduado', 'Docente', 'Universidad', 'Institución', 'Empresa'];
        if (empty($datos['esAdminCreador']) && !in_array($tipoPerfil, $perfilesPublicos, true)) {
            $tipoPerfil = 'Estudiante';
        }

        $nombreNuevaUni = trim((string)($datos['nombreNuevaUniversidad'] ?? ''));
        $telefonoUni    = trim((string)($datos['telefonoUniversidad'] ?? ($datos['celular'] ?? '')));
        if (in_array($tipoPerfil, ['Universidad', 'Institución'], true) && $idUni === null && $nombreNuevaUni !== '') {
            $instRepo  = new InstitucionRepository();
            $existente = $instRepo->buscarUniversidadPorNombre($nombreNuevaUni);
            if ($existente) {
                $idUni = (int)$existente['idUniversidad'];
            } else {
                $emailUni = $email;
                if ($instRepo->existeEmailUniversidad($emailUni)) {
                    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $nombreNuevaUni)) ?: 'institucion';
                    $emailUni = "{$slug}_" . time() . '@utell.edu.ar';
                }
                $idUni = $instRepo->crearUniversidad(
                    $nombreNuevaUni,
                    $emailUni,
                    $telefonoUni !== '' ? $telefonoUni : null,
                    'activo',
                    null,
                    (string)$datos['password']
                );
            }
        }

        $mapaRol = [
            'Aspirante'     => 2,
            'Postulante'    => 2,
            'Estudiante'    => 2,
            'Moderador'     => 3,
            'Graduado'      => 4,
            'Docente'       => 5,
            'Universidad'   => 6,
            'Institución'   => 6,
            'Empresa'       => 6,
            'Administrador' => 1,
            'Dueño'         => 7,
        ];
        if (empty($datos['esAdminCreador'])) {
            unset($mapaRol['Administrador'], $mapaRol['Moderador'], $mapaRol['Dueño']);
        } elseif (empty($datos['esDuenoCreador'])) {
            unset($mapaRol['Dueño']);
        }
        $idRol   = $mapaRol[$tipoPerfil] ?? 2;
        $mapaGrupo = [
            1 => 1,
            3 => 2,
            5 => 4,
            6 => 4,
            7 => 5,
        ];
        $idGrupo = $mapaGrupo[$idRol] ?? 3;

        $idUsuario = $this->usuarioRepo->registrarUsuarioConInscripcionYGrupo([
            'nombre'        => trim((string)$datos['nombre']),
            'apellido'      => trim((string)($datos['apellido'] ?? '')),
            'fNac'          => !empty($datos['fNac']) ? $datos['fNac'] : '2000-01-01',
            'email'         => $email,
            'passwordHash'  => password_hash($datos['password'], PASSWORD_DEFAULT),
            'fotoPerfil'    => $datos['fotoPerfil']  ?? '',
            'celular'       => $datos['celular']     ?? '',
            'tipoPerfil'    => $tipoPerfil,
            'descripcion'   => $datos['descripcion'] ?? '',
            'trayectoria'   => $datos['trayectoria'] ?? '',
            'idCiudad'      => $idCiudad,
            'idUniversidad' => $idUni,
            'idCarrera'     => $idCar,
            'idRol'         => $idRol,
        ], $idGrupo);

        if ($idUsuario <= 0) {
            return ['success' => false];
        }

        $auditoria = new AuditoriaRepository();
        $auditoria->registrar(
            $idUsuario,
            'REGISTRO',
            "Alta de usuario ({$email}, perfil {$tipoPerfil})",
            'usuarios',
            null,
            null,
            json_encode(['idUsuario' => $idUsuario, 'tipoPerfil' => $tipoPerfil, 'idUniversidad' => $idUni], JSON_UNESCAPED_UNICODE)
        );

        if (!empty($datos['esAdminCreador'])) {
            $this->usuarioRepo->marcarEmailVerificado($idUsuario);
            return [
                'success'              => true,
                'idUsuario'            => $idUsuario,
                'idUniversidad'        => $idUni,
                'email'                => $email,
                'requiereVerificacion' => false,
                'emailEnviado'         => false,
                'modoEnvio'            => 'admin',
                'codigoDemo'           => null,
            ];
        }

        $despacho = $this->despacharCodigoVerificacion(
            $idUsuario,
            $email,
            trim((string)$datos['nombre']),
            $tipoPerfil
        );
        $resMail = $despacho['resMail'];

        $auditoria->registrar(
            $idUsuario,
            'ENVIAR_EMAIL_CONFIRMACION',
            "Confirmación de correo despachada para {$email} (modo: {$resMail['modo']})",
            'usuarios',
            null,
            json_encode(['emailVerificado' => 0]),
            json_encode(['modoEnvio' => $resMail['modo'], 'enviado' => $resMail['enviado']], JSON_UNESCAPED_UNICODE)
        );

        return [
            'success'              => true,
            'idUsuario'            => $idUsuario,
            'idUniversidad'        => $idUni,
            'email'                => $email,
            'requiereVerificacion' => true,
            'emailEnviado'         => $resMail['enviado'],
            'modoEnvio'            => $resMail['modo'],
            'codigoDemo'           => $resMail['modo'] === 'demo' ? $despacho['codigo'] : null,
        ];
    }

    /**
     * Confirma el correo electrónico mediante código OTP de 6 dígitos o token JWT de enlace.
     */
    public function verificarEmail(?string $email, ?string $codigo, ?string $token = null): array {
        $tokenLimpio  = trim((string)$token);
        $emailLimpio  = trim((string)$email);
        $codigoLimpio = trim((string)$codigo);

        if ($tokenLimpio !== '') {
            $payload = JWTService::validarToken($tokenLimpio);
            if (!is_array($payload) || ($payload['accion'] ?? '') !== 'verificar_email') {
                throw new DomainException('El enlace de verificación es inválido o ha expirado.');
            }
            $idUsuario = (int)($payload['idUsuario'] ?? 0);
            $user = $idUsuario > 0
                ? $this->usuarioRepo->buscarPorIdRaw($idUsuario)
                : $this->usuarioRepo->buscarPorEmailRaw((string)($payload['email'] ?? ''));

            if (!$user) {
                throw new DomainException('No se encontró la cuenta asociada al enlace.');
            }
        } else {
            if ($emailLimpio === '' || $codigoLimpio === '') {
                throw new InvalidArgumentException('Debes ingresar tu correo electrónico y el código de 6 dígitos.');
            }
            $user = $this->usuarioRepo->buscarPorEmailRaw($emailLimpio);
            if (!$user) {
                throw new DomainException('No existe ninguna cuenta registrada con ese correo electrónico.');
            }
            if (isset($user->emailVerificado) && (int)$user->emailVerificado === 1) {
                return [
                    'success' => true,
                    'email'   => $user->email,
                    'mensaje' => 'Tu cuenta ya se encontraba verificada. Puedes iniciar sesión.',
                ];
            }
            $guardado = (string)($user->codigoVerificacion ?? '');
            if ($guardado === '' || !hash_equals($guardado, $codigoLimpio)) {
                throw new DomainException('El código de confirmación ingresado no es válido.');
            }
            if (!empty($user->verificacionExpira) && strtotime((string)$user->verificacionExpira) < time()) {
                throw new DomainException('El código de confirmación expiró. Solicita un reenvío.');
            }
        }

        if (isset($user->emailVerificado) && (int)$user->emailVerificado === 1) {
            return [
                'success' => true,
                'email'   => $user->email,
                'mensaje' => 'Tu cuenta ya se encontraba verificada. Puedes iniciar sesión.',
            ];
        }

        $idUsuario = (int)$user->idUsuario;
        $this->usuarioRepo->marcarEmailVerificado($idUsuario);

        (new AuditoriaRepository())->registrar(
            $idUsuario,
            'EMAIL_VERIFICADO',
            "Correo electrónico confirmado para {$user->email}",
            'usuarios',
            null,
            json_encode(['emailVerificado' => 0]),
            json_encode(['emailVerificado' => 1])
        );

        return [
            'success' => true,
            'email'   => $user->email,
            'mensaje' => '¡Correo confirmado exitosamente! Ya puedes iniciar sesión en U-Tell.',
        ];
    }

    /**
     * Regenera y reenvía el código de confirmación de email para una cuenta pendiente.
     */
    public function reenviarVerificacion(string $email): array {
        $emailLimpio = trim($email);
        if ($emailLimpio === '') {
            throw new InvalidArgumentException('Debes indicar el correo electrónico.');
        }

        $user = $this->usuarioRepo->buscarPorEmailRaw($emailLimpio);
        if (!$user) {
            throw new DomainException('No existe ninguna cuenta registrada con ese correo electrónico.');
        }

        if (isset($user->emailVerificado) && (int)$user->emailVerificado === 1) {
            return [
                'success'      => true,
                'yaVerificado' => true,
                'email'        => $user->email,
                'mensaje'      => 'Esta cuenta ya se encuentra verificada. Puedes iniciar sesión directamente.',
            ];
        }

        $idUsuario = (int)$user->idUsuario;
        $despacho  = $this->despacharCodigoVerificacion(
            $idUsuario,
            $user->email,
            (string)$user->nombre,
            (string)($user->tipoPerfil ?? 'Estudiante')
        );
        $resMail = $despacho['resMail'];

        (new AuditoriaRepository())->registrar(
            $idUsuario,
            'REENVIAR_EMAIL_CONFIRMACION',
            "Reenvío de código de verificación para {$user->email} (modo: {$resMail['modo']})",
            'usuarios',
            null,
            null,
            json_encode(['modoEnvio' => $resMail['modo'], 'enviado' => $resMail['enviado']], JSON_UNESCAPED_UNICODE)
        );

        return [
            'success'      => true,
            'yaVerificado' => false,
            'email'        => $user->email,
            'emailEnviado' => $resMail['enviado'],
            'modoEnvio'    => $resMail['modo'],
            'codigoDemo'   => $resMail['modo'] === 'demo' ? $despacho['codigo'] : null,
            'mensaje'      => $resMail['enviado']
                ? 'Te enviamos un nuevo código de confirmación a tu correo.'
                : 'Se generó un nuevo código de verificación en modo demo.',
        ];
    }
}
