<?php
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Firebase\JWT\JWT;
use Firebase\JWT\JWK;

require_once __DIR__ . '/../Services/AuthService.php';
require_once __DIR__ . '/../Services/JWTService.php';
require_once __DIR__ . '/../Services/RateLimitService.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';

// POST /login (y alias /auth/login)
$loginHandler = function(Request $request, Response $response) {
    $ip = getClientIp() ?: 'unknown';
    $rl = RateLimitService::getInstance()->consumir('login', $ip, 20, 300);
    if (!$rl['permitido']) {
        return errorResponse($response, 'Demasiados intentos. Esperá unos minutos antes de volver a intentar.', 429);
    }

    $email    = trim((string)($request->getParam('email') ?? ''));
    $password = (string)($request->getParam('password') ?? '');

    if ($email === '' || $password === '') {
        return errorResponse($response, 'Email y contraseña son requeridos.', 400);
    }

    try {
        $usuario = AuthService::getInstance()->login($email, $password);
        if ($usuario) {
            return jsonResponse($response, $usuario);
        }
        return errorResponse($response, 'Email o contraseña incorrectos.', 401);
    } catch (DomainException $e) {
        $msg = $e->getMessage();
        if (strpos($msg, 'EMAIL_NO_VERIFICADO|') === 0) {
            return jsonResponse($response, [
                'error'                => true,
                'requiereVerificacion' => true,
                'email'                => $email,
                'mensaje'              => substr($msg, strlen('EMAIL_NO_VERIFICADO|')),
            ], 403);
        }
        return errorResponse($response, $msg, 403);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al procesar el inicio de sesión.', 500, $e);
    }
};
$app->post('/login', $loginHandler);
$app->post('/auth/login', $loginHandler);

// POST /login/google (y alias /auth/google)
$googleLoginHandler = function(Request $request, Response $response) {
    $credential = (string)($request->getParam('credential') ?? '');

    if ($credential === '') {
        return errorResponse($response, 'Token de Google no recibido.', 400);
    }

    $clientId = getenv('GOOGLE_CLIENT_ID') ?: ($_SERVER['GOOGLE_CLIENT_ID'] ?? '1006778619711-0i6f58gnnfdpgh6r8mjl2i1gf2tlsnv1.apps.googleusercontent.com');
    if (empty($clientId)) {
        return errorResponse($response, 'Login con Google no está configurado en el servidor.', 501);
    }

    try {
        $jwksCache = sys_get_temp_dir() . '/google_jwks_cache.json';
        $cacheLife = 3600;

        if (file_exists($jwksCache) && (time() - filemtime($jwksCache)) < $cacheLife) {
            $jwksJson = file_get_contents($jwksCache);
        } else {
            $ch = curl_init('https://www.googleapis.com/oauth2/v3/certs');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $jwksJson = curl_exec($ch);
            $curlErr  = curl_errno($ch);
            curl_close($ch);
            if ($curlErr || !$jwksJson) {
                throw new RuntimeException('No se pudo obtener las claves públicas de Google.');
            }
            file_put_contents($jwksCache, $jwksJson);
        }

        $jwks = json_decode($jwksJson, true);
        if (empty($jwks['keys'])) {
            throw new RuntimeException('JWKS de Google inválido.');
        }

        $keys    = JWK::parseKeySet($jwks);
        $decoded = (array) JWT::decode($credential, $keys);

        if (($decoded['aud'] ?? '') !== $clientId) {
            throw new DomainException('Token de Google no es válido para esta aplicación.');
        }
        if (!in_array($decoded['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new DomainException('Emisor del token de Google no reconocido.');
        }
        if (empty($decoded['email'])) {
            throw new DomainException('El token de Google no contiene un email válido.');
        }

        $usuario = AuthService::getInstance()->loginOrCreateGoogle(
            $decoded['email'],
            $decoded['name']        ?? '',
            $decoded['given_name']  ?? '',
            $decoded['family_name'] ?? '',
            $decoded['picture']     ?? ''
        );

        return jsonResponse($response, $usuario);
    } catch (DomainException $e) {
        $msg = $e->getMessage();
        if (strpos($msg, 'EMAIL_NO_VERIFICADO|') === 0) {
            return jsonResponse($response, [
                'error'                => true,
                'requiereVerificacion' => true,
                'email'                => $decoded['email'] ?? '',
                'mensaje'              => substr($msg, strlen('EMAIL_NO_VERIFICADO|')),
            ], 403);
        }
        return errorResponse($response, $msg, 403);
    } catch (Exception $e) {
        return errorResponse($response, 'No fue posible verificar la credencial de Google.', 401, $e);
    }
};
$app->post('/login/google', $googleLoginHandler);
$app->post('/auth/google', $googleLoginHandler);

// POST /usuarios/nuevo
$app->post('/usuarios/nuevo', function(Request $request, Response $response) {
    $esAdminCreador = false;
    $esDuenoCreador = false;
    $authHeader = $request->getHeaderLine('Authorization') ?: ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($authHeader === '' && function_exists('apache_request_headers')) {
        $hdrs = apache_request_headers();
        $authHeader = $hdrs['Authorization'] ?? $hdrs['authorization'] ?? '';
    }
    if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
        $payload = JWTService::validarToken($m[1]);
        if (is_array($payload)) {
            $pRol    = (int)($payload['idRol'] ?? 0);
            $pPerfil = trim((string)($payload['tipoPerfil'] ?? ''));
            $pNomRol = trim((string)($payload['nombreRol'] ?? ''));
            if ($pPerfil === 'Dueño' || $pNomRol === 'Dueño' || $pRol === 7) {
                $esAdminCreador = true;
                $esDuenoCreador = true;
            } elseif ($pRol === 1 || $pPerfil === 'Administrador') {
                $esAdminCreador = true;
            }
        }
    }

    $datos = [
        'nombre'         => $request->getParam('nombre'),
        'apellido'       => $request->getParam('apellido'),
        'fNac'           => $request->getParam('fNac'),
        'email'          => $request->getParam('email'),
        'password'       => $request->getParam('password'),
        'fotoPerfil'     => $request->getParam('fotoPerfil')    ?? '',
        'celular'        => $request->getParam('celular')       ?? '',
        'tipoPerfil'     => $request->getParam('tipoPerfil'),
        'descripcion'    => $request->getParam('descripcion')   ?? '',
        'trayectoria'    => $request->getParam('trayectoria')   ?? '',
        'pais'           => $request->getParam('pais'),
        'provincia'      => $request->getParam('provincia'),
        'ciudad'         => $request->getParam('ciudad'),
        'idUniversidad'          => $request->getParam('idUniversidad') ?? null,
        'idCarrera'              => $request->getParam('idCarrera')     ?? null,
        'nombreNuevaUniversidad' => $request->getParam('nombreNuevaUniversidad') ?? '',
        'telefonoUniversidad'    => $request->getParam('telefonoUniversidad')    ?? '',
        'esAdminCreador'         => $esAdminCreador,
        'esDuenoCreador'         => $esDuenoCreador,
    ];

    if (empty(trim((string)$datos['nombre'])) || empty(trim((string)$datos['email'])) || empty($datos['password'])) {
        return errorResponse($response, 'Nombre, email y contraseña son requeridos.', 400);
    }
    if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
        return errorResponse($response, 'El formato del correo electrónico no es válido.', 400);
    }

    try {
        $res = AuthService::getInstance()->registro($datos);
        if (!empty($res['success'])) {
            $payload = [
                'mensaje'              => !empty($res['requiereVerificacion'])
                    ? (!empty($res['emailEnviado'])
                        ? 'Cuenta creada. Te enviamos un código de 6 dígitos a tu correo electrónico.'
                        : 'Cuenta creada, pero no se pudo enviar el correo de confirmación. Revisá la configuración SMTP del servidor y presioná Reenviar código.')
                    : 'Nuevo usuario guardado.',
                'requiereVerificacion' => !empty($res['requiereVerificacion']),
                'email'                => $res['email'] ?? $datos['email'],
                'emailEnviado'         => !empty($res['emailEnviado']),
                'modoEnvio'            => $res['modoEnvio'] ?? 'admin',
            ];
            if (!empty($res['idUniversidad'])) {
                $payload['idUniversidad'] = $res['idUniversidad'];
            }
            return jsonResponse($response, $payload, 201);
        }
        return errorResponse($response, 'No se pudo completar el registro del usuario.', 500);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 409);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al registrar el usuario.', 500, $e);
    }
});

// POST/GET /verificar-email (y alias /auth/verificar-email)
$verificarEmailHandler = function(Request $request, Response $response) {
    $ip = getClientIp() ?: 'unknown';
    $rl = RateLimitService::getInstance()->consumir('verificar_email', $ip, 12, 600);
    if (!$rl['permitido']) {
        return errorResponse($response, 'Demasiados intentos. Esperá unos minutos antes de volver a intentar.', 429);
    }

    $email  = $request->getParam('email')  ?? $request->getQueryParam('email');
    $codigo = $request->getParam('codigo') ?? $request->getQueryParam('codigo');
    $token  = $request->getParam('token')  ?? $request->getQueryParam('token');

    try {
        $res = AuthService::getInstance()->verificarEmail(
            $email !== null ? (string)$email : null,
            $codigo !== null ? (string)$codigo : null,
            $token !== null ? (string)$token : null
        );
        return jsonResponse($response, $res);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al verificar el correo electrónico.', 500, $e);
    }
};
$app->post('/verificar-email', $verificarEmailHandler);
$app->post('/auth/verificar-email', $verificarEmailHandler);
$app->get('/verificar-email', $verificarEmailHandler);

// POST /reenviar-verificacion (y alias /auth/reenviar-verificacion)
$reenviarVerificacionHandler = function(Request $request, Response $response) {
    $ip = getClientIp() ?: 'unknown';
    $rl = RateLimitService::getInstance()->consumir('reenviar_verificacion', $ip, 4, 900);
    if (!$rl['permitido']) {
        return errorResponse($response, 'Demasiados intentos. Esperá unos minutos antes de volver a intentar.', 429);
    }

    $email = trim((string)($request->getParam('email') ?? ''));
    if ($email === '') {
        return errorResponse($response, 'Debes ingresar tu correo electrónico.', 400);
    }

    try {
        $res = AuthService::getInstance()->reenviarVerificacion($email);
        return jsonResponse($response, $res);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 404);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al reenviar el código de verificación.', 500, $e);
    }
};
$app->post('/reenviar-verificacion', $reenviarVerificacionHandler);
$app->post('/auth/reenviar-verificacion', $reenviarVerificacionHandler);

// POST /logout (y alias /auth/logout) — Auditoría Login-Logout protegida por JWT
$logoutHandler = function(Request $request, Response $response) {
    $payload   = getAuthPayload($request);
    $idUsuario = getAuthUserId($request);
    $email     = trim((string)($payload['email'] ?? ''));

    try {
        require_once __DIR__ . '/../Repositories/AuditoriaRepository.php';
        (new AuditoriaRepository())->registrar(
            $idUsuario > 0 ? $idUsuario : null,
            'LOGOUT',
            'Cierre de sesión voluntario' . ($email !== '' ? " ({$email})" : ''),
            'usuarios',
            null,
            json_encode(['sesion' => 'ACTIVA']),
            json_encode(['sesion' => 'CERRADA_LOGOUT'])
        );
        return jsonResponse($response, ['success' => true, 'mensaje' => 'Sesión cerrada y registrada en auditoría.']);
    } catch (Exception $e) {
        return jsonResponse($response, ['success' => true]);
    }
};
$app->post('/logout', $logoutHandler)->add(new AuthMiddleware());
$app->post('/auth/logout', $logoutHandler)->add(new AuthMiddleware());

// POST /recuperar-clave — Recuperación de contraseña con fecha de nacimiento obligatoria
$recuperarClaveHandler = function(Request $request, Response $response) {
    $ip = getClientIp() ?: 'unknown';
    $rl = RateLimitService::getInstance()->consumir('recuperar_clave', $ip, 5, 900);
    if (!$rl['permitido']) {
        return errorResponse($response, 'Demasiados intentos. Esperá unos minutos antes de volver a intentar.', 429);
    }

    $email      = trim((string)($request->getParam('email') ?? ''));
    $fNac       = trim((string)($request->getParam('fNac') ?? ''));
    $nuevaClave = trim((string)($request->getParam('nuevaClave') ?? ''));

    if ($email === '' || $fNac === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fNac) || strlen($nuevaClave) < 6) {
        return errorResponse($response, 'Debes ingresar correo electrónico, fecha de nacimiento (AAAA-MM-DD) y una nueva contraseña de al menos 6 caracteres.', 400);
    }

    try {
        require_once __DIR__ . '/../Services/SeguridadService.php';
        $ok = SeguridadService::getInstance()->recuperarClavePorEmail($email, $fNac, $nuevaClave);
        return jsonResponse($response, [
            'success' => $ok,
            'mensaje' => 'Contraseña restablecida con éxito. Ya puedes iniciar sesión.'
        ]);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al procesar la recuperación de contraseña.', 500, $e);
    }
};
$app->post('/recuperar-clave', $recuperarClaveHandler);
$app->post('/auth/recuperar-clave', $recuperarClaveHandler);
