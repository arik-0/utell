<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/SeguridadRepository.php';
require_once __DIR__ . '/AuditoriaRepository.php';

/**
 * Repositorio de Moderación de Contenidos y Gestión Administrativa de Cuentas.
 */
class ModeracionRepository {
    private $db;
    private SeguridadRepository $seguridadRepo;

    public function __construct(?SeguridadRepository $seguridadRepo = null) {
        $this->db            = db::getInstance()->getConnection();
        $this->seguridadRepo = $seguridadRepo ?? new SeguridadRepository();
    }

    private function sincronizarIntegridad(string $tabla): void {
        require_once __DIR__ . '/../Services/IntegridadService.php';
        IntegridadService::getInstance()->sincronizarTablaSiInicializada($tabla);
    }

    /**
     * Modera una publicación mediante baja lógica, cierre o reactivación con trazabilidad.
     */
    public function moderarPublicacion(int $idModerador, int $idPublicacion, string $accion, ?string $motivo = null): array {
        if (!$this->seguridadRepo->tienePermiso($idModerador, 'MODERATE_CONTENT')) {
            throw new DomainException("Acceso denegado: Se requieren permisos de moderador o administrador.");
        }

        $stmtPrev = $this->db->prepare("SELECT idPublicacion, titulo, estado, resuelta FROM publicaciones WHERE idPublicacion = :id LIMIT 1");
        $stmtPrev->execute([':id' => $idPublicacion]);
        $prevRow = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        $valorOriginal = $prevRow ? json_encode(['estado' => $prevRow['estado'] ?? 'activo', 'resuelta' => (int)($prevRow['resuelta'] ?? 0)], JSON_UNESCAPED_UNICODE) : null;

        $auditoria = new AuditoriaRepository();

        if ($accion === 'eliminar') {
            $stmtDel = $this->db->prepare("UPDATE publicaciones SET estado = 'eliminado' WHERE idPublicacion = :id");
            $stmtDel->execute([':id' => $idPublicacion]);

            $valorNuevo = json_encode(['estado' => 'eliminado', 'motivo' => $motivo ?: 'Contenido inapropiado'], JSON_UNESCAPED_UNICODE);
            $auditoria->registrar(
                $idModerador,
                'DELETE_PUBLICACION',
                "Moderada por ID {$idModerador}. Motivo: " . ($motivo ?: 'Contenido inapropiado') . ". Post: {$idPublicacion}",
                'publicaciones',
                null,
                $valorOriginal,
                $valorNuevo
            );

            $this->sincronizarIntegridad('publicaciones');
            return ['success' => true, 'mensaje' => 'Publicación dada de baja por el equipo de moderación.'];
        } elseif ($accion === 'cerrar') {
            $stmtUpd = $this->db->prepare("UPDATE publicaciones SET resuelta = 1 WHERE idPublicacion = :id");
            $stmtUpd->execute([':id' => $idPublicacion]);

            $valorNuevo = json_encode(['estado' => $prevRow['estado'] ?? 'activo', 'resuelta' => 1], JSON_UNESCAPED_UNICODE);
            $auditoria->registrar(
                $idModerador,
                'CERRAR_PUBLICACION',
                "Cerrada/resuelta por ID {$idModerador}. Post: {$idPublicacion}",
                'publicaciones',
                null,
                $valorOriginal,
                $valorNuevo
            );

            $this->sincronizarIntegridad('publicaciones');
            return ['success' => true, 'mensaje' => 'Publicación cerrada/resuelta con éxito.'];
        } elseif ($accion === 'reactivar') {
            $stmtReac = $this->db->prepare("UPDATE publicaciones SET estado = 'activo', resuelta = 0 WHERE idPublicacion = :id");
            $stmtReac->execute([':id' => $idPublicacion]);

            $valorNuevo = json_encode(['estado' => 'activo', 'resuelta' => 0], JSON_UNESCAPED_UNICODE);
            $auditoria->registrar(
                $idModerador,
                'REACTIVAR_PUBLICACION',
                "Reactivada por ID {$idModerador}. Post: {$idPublicacion}",
                'publicaciones',
                null,
                $valorOriginal,
                $valorNuevo
            );

            $this->sincronizarIntegridad('publicaciones');
            return ['success' => true, 'mensaje' => 'Publicación reactivada como activa en el muro.'];
        }

        throw new InvalidArgumentException("Acción de moderación no reconocida.");
    }

    public function obtenerPublicacionesModerables(): array {
        $sql = "SELECT p.idPublicacion, p.idUsuario, p.tipoPublicacion, p.titulo, p.fecha, p.hora,
                       p.idUniversidad, p.idSede, p.idCarrera,
                       p.puntuacionClima, p.puntuacionInfraestructura, p.puntuacionAcademica,
                       p.texto, COALESCE(p.estado, 'activo') as estado, COALESCE(p.resuelta, 0) as resuelta,
                       u.nombre, u.apellido, u.email, u.fotoPerfil, u.tipoPerfil,
                       uni.nombre as nombreUniversidad,
                       c.nombre as nombreCarrera,
                       (SELECT COUNT(*) FROM respuestas r WHERE r.idPublicacion = p.idPublicacion) as cantidadRespuestas,
                       (SELECT COUNT(*) FROM favoritos f WHERE f.idPublicacion = p.idPublicacion AND f.estado = 'activo') as likes
                FROM publicaciones p
                INNER JOIN usuarios u ON p.idUsuario = u.idUsuario
                LEFT JOIN universidades uni ON p.idUniversidad = uni.idUniversidad
                LEFT JOIN carreras c ON p.idCarrera = c.idCarrera
                ORDER BY p.idPublicacion DESC
                LIMIT 150";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerUsuariosAdmin(): array {
        $this->seguridadRepo->asegurarTablasRbac();
        $sql = "SELECT u.idUsuario, u.nombre, u.apellido, u.email, u.celular, u.fNac,
                       u.tipoPerfil, u.idRol, u.idUniversidad, u.idCarrera,
                       COALESCE(u.estadoCuenta, 'activo') as estadoCuenta,
                       COALESCE(r.nombreRol, u.tipoPerfil) as nombreRol,
                       u.fotoPerfil,
                       uni.nombre as nombreUniversidad,
                       (SELECT COUNT(*) FROM publicaciones p WHERE p.idUsuario = u.idUsuario) as totalPublicaciones
                FROM usuarios u
                LEFT JOIN roles r ON u.idRol = r.idRol
                LEFT JOIN universidades uni ON u.idUniversidad = uni.idUniversidad
                ORDER BY u.idUsuario DESC
                LIMIT 200";
        $usuarios = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $gruposPorUsuario = [];
        try {
            $rowsGrp = $this->db->query("
                SELECT dgp.idUsuario, gp.idGrupoPermiso, gp.nombre
                FROM detalle_grupo_permiso dgp
                INNER JOIN grupos_permiso gp ON dgp.idGrupoPermiso = gp.idGrupoPermiso
                ORDER BY gp.idGrupoPermiso ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsGrp as $rg) {
                $uid = (int)$rg['idUsuario'];
                $gruposPorUsuario[$uid][] = [
                    'idGrupoPermiso' => (int)$rg['idGrupoPermiso'],
                    'nombre'         => $rg['nombre'],
                ];
            }
        } catch (Exception $e) {}

        foreach ($usuarios as &$u) {
            $u['grupos'] = $gruposPorUsuario[(int)$u['idUsuario']] ?? [];
        }
        return $usuarios;
    }

    public function actualizarUsuarioAdmin(int $idUsuario, array $datos, ?int $idActor = null): bool {
        $stmtOld = $this->db->prepare("
            SELECT idUsuario, nombre, apellido, email, celular, fNac, tipoPerfil, idRol, idUniversidad, idCarrera,
                   COALESCE(estadoCuenta, 'activo') AS estadoCuenta
            FROM usuarios
            WHERE idUsuario = :id LIMIT 1
        ");
        $stmtOld->execute([':id' => $idUsuario]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            return false;
        }

        $nombre        = trim((string)($datos['nombre'] ?? $old['nombre']));
        $apellido      = trim((string)($datos['apellido'] ?? $old['apellido']));
        $email         = trim((string)($datos['email'] ?? $old['email']));
        $celular       = array_key_exists('celular', $datos) ? ($datos['celular'] ?: null) : $old['celular'];
        $fNac          = !empty($datos['fNac']) ? $datos['fNac'] : $old['fNac'];
        $tipoPerfil    = trim((string)($datos['tipoPerfil'] ?? $old['tipoPerfil']));
        $idRol         = !empty($datos['idRol']) ? (int)$datos['idRol'] : (int)$old['idRol'];
        $idUniversidad = array_key_exists('idUniversidad', $datos) ? (!empty($datos['idUniversidad']) ? (int)$datos['idUniversidad'] : null) : ($old['idUniversidad'] ? (int)$old['idUniversidad'] : null);
        $idCarrera     = array_key_exists('idCarrera', $datos) ? (!empty($datos['idCarrera']) ? (int)$datos['idCarrera'] : null) : ($old['idCarrera'] ? (int)$old['idCarrera'] : null);
        $estadoCuenta  = !empty($datos['estadoCuenta']) ? trim((string)$datos['estadoCuenta']) : $old['estadoCuenta'];

        $this->seguridadRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, $idRol, $tipoPerfil);

        $sql = "UPDATE usuarios
                SET nombre = :nombre, apellido = :apellido, email = :email, celular = :celular,
                    fNac = :fNac, tipoPerfil = :tipoPerfil, idRol = :idRol,
                    idUniversidad = :idUni, idCarrera = :idCar, estadoCuenta = :estado
                WHERE idUsuario = :id";
        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute([
            ':nombre'     => $nombre,
            ':apellido'   => $apellido,
            ':email'      => $email,
            ':celular'    => $celular,
            ':fNac'       => $fNac,
            ':tipoPerfil' => $tipoPerfil,
            ':idRol'      => $idRol,
            ':idUni'      => $idUniversidad,
            ':idCar'      => $idCarrera,
            ':estado'     => $estadoCuenta,
            ':id'         => $idUsuario,
        ]);

        if ($ok) {
            if (isset($datos['grupos']) && is_array($datos['grupos'])) {
                $this->seguridadRepo->sincronizarGruposUsuario($idUsuario, $datos['grupos'], $idActor);
            }
            $nuevo = [
                'nombre' => $nombre, 'apellido' => $apellido, 'email' => $email,
                'tipoPerfil' => $tipoPerfil, 'idRol' => $idRol,
                'idUniversidad' => $idUniversidad, 'idCarrera' => $idCarrera,
                'estadoCuenta' => $estadoCuenta,
            ];
            (new AuditoriaRepository())->registrar(
                $idActor,
                'MODIFICAR_USUARIO_ADMIN',
                "Usuario #{$idUsuario} ({$email}) modificado administrativamente",
                'usuarios',
                null,
                json_encode($old, JSON_UNESCAPED_UNICODE),
                json_encode($nuevo, JSON_UNESCAPED_UNICODE)
            );
            $this->sincronizarIntegridad('usuarios');
        }
        return $ok;
    }

    public function cambiarRolUsuario(int $idUsuario, int $idRol, ?int $idActor = null): bool {
        $this->seguridadRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, $idRol, null);

        $stmtPrev = $this->db->prepare("
            SELECT u.idRol, u.tipoPerfil, r.nombreRol
            FROM usuarios u
            LEFT JOIN roles r ON u.idRol = r.idRol
            WHERE u.idUsuario = :id LIMIT 1
        ");
        $stmtPrev->execute([':id' => $idUsuario]);
        $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);

        $stmtNewRol = $this->db->prepare("SELECT nombreRol FROM roles WHERE idRol = :idRol LIMIT 1");
        $stmtNewRol->execute([':idRol' => $idRol]);
        $nuevoNombreRol = $stmtNewRol->fetchColumn() ?: "Rol #{$idRol}";

        $stmt = $this->db->prepare("UPDATE usuarios SET idRol = :rol WHERE idUsuario = :id");
        $ok = $stmt->execute([':rol' => $idRol, ':id' => $idUsuario]);
        if ($ok) {
            $valorOrig  = $prev ? json_encode(['idRol' => (int)$prev['idRol'], 'nombreRol' => $prev['nombreRol'] ?? $prev['tipoPerfil']], JSON_UNESCAPED_UNICODE) : null;
            $valorNuevo = json_encode(['idRol' => $idRol, 'nombreRol' => $nuevoNombreRol], JSON_UNESCAPED_UNICODE);

            (new AuditoriaRepository())->registrar(
                $idActor,
                'CAMBIAR_ROL',
                "Usuario #{$idUsuario}: rol cambiado de '" . ($prev['nombreRol'] ?? $prev['idRol'] ?? 'N/A') . "' a '{$nuevoNombreRol}'",
                'usuarios',
                null,
                $valorOrig,
                $valorNuevo
            );
            $this->sincronizarIntegridad('usuarios');
        }
        return $ok;
    }

    public function cambiarEstadoUsuario(int $idUsuario, string $accion, ?int $idActor = null): bool {
        $stmtPrev = $this->db->prepare("SELECT idUsuario, email, idRol, tipoPerfil, COALESCE(estadoCuenta, 'activo') AS estadoCuenta FROM usuarios WHERE idUsuario = :id LIMIT 1");
        $stmtPrev->execute([':id' => $idUsuario]);
        $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);

        $esBloquear = ($accion === 'bloquear' || $accion === 'inactivo');
        if ($esBloquear && $idActor !== null && $idUsuario === $idActor) {
            throw new DomainException("No puedes bloquear tu propia cuenta activa.");
        }
        $this->seguridadRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, null, null);
        if ($esBloquear && $prev && ((int)($prev['idRol'] ?? 0) === 1 || ($prev['tipoPerfil'] ?? '') === 'Administrador')) {
            $actorEsDueno = ($idActor !== null && $idActor > 0) ? $this->seguridadRepo->esUsuarioDueno($idActor) : false;
            if (!$actorEsDueno) {
                throw new DomainException("Solo el rol Dueño puede bloquear una cuenta de Administrador.");
            }
        }

        $nuevoEstado = $esBloquear ? 'inactivo' : 'activo';
        $stmt = $this->db->prepare("UPDATE usuarios SET estadoCuenta = :estado WHERE idUsuario = :id");
        $ok = $stmt->execute([':estado' => $nuevoEstado, ':id' => $idUsuario]);

        if ($ok) {
            $valorOrig  = $prev ? json_encode(['estadoCuenta' => $prev['estadoCuenta']], JSON_UNESCAPED_UNICODE) : null;
            $valorNuevo = json_encode(['estadoCuenta' => $nuevoEstado], JSON_UNESCAPED_UNICODE);

            (new AuditoriaRepository())->registrar(
                $idActor,
                $nuevoEstado === 'inactivo' ? 'BLOQUEAR_USUARIO' : 'REACTIVAR_USUARIO',
                "Estado de cuenta de usuario #{$idUsuario} (" . ($prev['email'] ?? '') . ") cambiado a '{$nuevoEstado}'",
                'usuarios',
                null,
                $valorOrig,
                $valorNuevo
            );
            $this->sincronizarIntegridad('usuarios');
        }
        return $ok;
    }

    public function resetearClaveUsuario(int $idUsuario, string $nuevaClave, ?int $idActor = null): bool {
        $stmtPrev = $this->db->prepare("SELECT idUsuario, email, idRol, tipoPerfil FROM usuarios WHERE idUsuario = :id LIMIT 1");
        $stmtPrev->execute([':id' => $idUsuario]);
        $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prev) {
            throw new DomainException("El usuario especificado no existe.");
        }
        $this->seguridadRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, null, null);

        $hash = password_hash($nuevaClave, PASSWORD_BCRYPT);
        $stmt = $this->db->prepare("UPDATE usuarios SET password = :pass WHERE idUsuario = :id");
        $ok = $stmt->execute([':pass' => $hash, ':id' => $idUsuario]);

        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'RESETEAR_CLAVE',
                "Clave reseteada administrativamente para usuario #{$idUsuario} ({$prev['email']})",
                'usuarios',
                null,
                json_encode(['passwordHash' => '***HASH_ANTERIOR***']),
                json_encode(['passwordHash' => '***NUEVO_HASH_BCRYPT***'])
            );
        }
        return $ok;
    }

    /**
     * Recuperación de clave exigiendo email y fecha de nacimiento obligatoria.
     */
    public function recuperarClavePorEmail(string $email, string $fNac, string $nuevaClave): bool {
        $fNacLimpia = trim($fNac);
        if ($fNacLimpia === '') {
            throw new DomainException("La fecha de nacimiento es obligatoria para verificar tu identidad.");
        }

        $stmt = $this->db->prepare("SELECT idUsuario, email, fNac, idRol, tipoPerfil, estadoCuenta FROM usuarios WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => trim($email)]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new DomainException("No se encontró ninguna cuenta asociada a ese correo electrónico.");
        }

        if (isset($user['estadoCuenta']) && $user['estadoCuenta'] !== 'activo' && $user['estadoCuenta'] !== '') {
            throw new DomainException("La cuenta no se encuentra activa para restablecer su contraseña.");
        }

        $idRolUser  = (int)($user['idRol'] ?? 0);
        $perfilUser = trim((string)($user['tipoPerfil'] ?? ''));
        if (in_array($idRolUser, [1, 3, 7], true) || in_array($perfilUser, ['Dueño', 'Administrador', 'Moderador'], true)) {
            throw new DomainException("Las cuentas administrativas y de moderación deben restablecer su contraseña desde el panel de seguridad o contactando al Dueño.");
        }

        if (empty($user['fNac']) || $user['fNac'] === '0000-00-00' || $user['fNac'] !== $fNacLimpia) {
            throw new DomainException("La fecha de nacimiento ingresada no coincide con nuestros registros.");
        }

        $hash = password_hash($nuevaClave, PASSWORD_BCRYPT);
        $stmtUpd = $this->db->prepare("UPDATE usuarios SET password = :pass WHERE idUsuario = :id");
        $ok = $stmtUpd->execute([':pass' => $hash, ':id' => (int)$user['idUsuario']]);

        if ($ok) {
            (new AuditoriaRepository())->registrar(
                (int)$user['idUsuario'],
                'RECUPERAR_CLAVE',
                "Recuperación de contraseña completada para {$user['email']}",
                'usuarios',
                null,
                json_encode(['passwordHash' => '***HASH_ANTERIOR***']),
                json_encode(['passwordHash' => '***RECUPERADO_BCRYPT***'])
            );
        }
        return $ok;
    }
}
