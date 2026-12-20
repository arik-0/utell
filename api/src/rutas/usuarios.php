<?php
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

require_once __DIR__ . '/../Services/UsuarioService.php';
require_once __DIR__ . '/../Services/JWTService.php';
require_once __DIR__ . '/../Services/SeguridadService.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';

/**
 * Intenta resolver el usuario autenticado de forma opcional (sin exigir JWT)
 * para decidir si se incluyen campos privados (email, fNac, celular) en rutas GET públicas.
 */
$obtenerActorOpcional = static function(Request $request): array {
    $authHeader = $request->getHeaderLine('Authorization');
    if (empty($authHeader) && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $k => $v) {
            if (strtolower($k) === 'authorization') {
                $authHeader = $v;
                break;
            }
        }
    }
    if (empty($authHeader) && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (empty($authHeader) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }

    if (!$authHeader || !preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        return ['idUsuario' => 0, 'esAdmin' => false];
    }

    $payload = JWTService::validarToken(trim($matches[1]));
    if (!is_array($payload)) {
        return ['idUsuario' => 0, 'esAdmin' => false];
    }

    $idUsuario = isset($payload['idUsuario']) ? (int)$payload['idUsuario'] : 0;
    $esAdmin   = false;
    if ($idUsuario > 0 && empty($payload['esUniversidadDirecta'])) {
        try {
            $esAdmin = SeguridadService::getInstance()->tienePermiso($idUsuario, 'MANAGE_USERS');
        } catch (Throwable $e) {
            $esAdmin = false;
        }
    }

    return ['idUsuario' => $idUsuario, 'esAdmin' => $esAdmin];
};

$sanitizarUsuarioPublico = static function(array $u, bool $incluirPrivados): array {
    unset($u['password'], $u['codigoVerificacion'], $u['verificacionExpira'], $u['dvh']);
    if (!$incluirPrivados) {
        unset($u['email'], $u['fNac'], $u['celular']);
    }
    return $u;
};

// GET Todos los usuarios — público (oculta PII salvo para administradores con MANAGE_USERS)
$app->get('/usuarios', function(Request $request, Response $response) use ($obtenerActorOpcional, $sanitizarUsuarioPublico) {
    $actor = $obtenerActorOpcional($request);
    try {
        $usuarios = UsuarioService::getInstance()->obtenerTodosLosUsuarios();
        $salida   = array_map(
            static fn($u) => is_array($u) ? $sanitizarUsuarioPublico($u, $actor['esAdmin']) : $u,
            $usuarios
        );
        return jsonResponse($response, $salida);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar el listado de usuarios.', 500, $e);
    }
});

// GET Perfil completo por ID — público (oculta PII salvo para titular o administrador)
$app->get('/usuarios/{id:[0-9]+}', function(Request $request, Response $response, array $args) use ($obtenerActorOpcional, $sanitizarUsuarioPublico) {
    $id    = (int)$args['id'];
    $actor = $obtenerActorOpcional($request);
    try {
        $usuario = UsuarioService::getInstance()->obtenerPerfilCompleto($id);
        if ($usuario) {
            $incluirPrivados = $actor['esAdmin'] || ($actor['idUsuario'] > 0 && $actor['idUsuario'] === $id);
            return jsonResponse($response, $sanitizarUsuarioPublico($usuario, $incluirPrivados));
        }
        return errorResponse($response, 'No existe usuario con este ID.', 404);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al obtener el perfil del usuario.', 500, $e);
    }
});

// GET Perfil por ID (alias) — público (oculta PII salvo para titular o administrador)
$app->get('/perfil/{id:[0-9]+}', function(Request $request, Response $response, array $args) use ($obtenerActorOpcional, $sanitizarUsuarioPublico) {
    $id    = (int)$args['id'];
    $actor = $obtenerActorOpcional($request);
    try {
        $usuario = UsuarioService::getInstance()->obtenerUsuarioPorId($id);
        if ($usuario) {
            $incluirPrivados = $actor['esAdmin'] || ($actor['idUsuario'] > 0 && $actor['idUsuario'] === $id);
            return jsonResponse($response, [$sanitizarUsuarioPublico($usuario, $incluirPrivados)]);
        }
        return errorResponse($response, 'No existe usuario con este ID.', 404);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al obtener los datos del perfil.', 500, $e);
    }
});

// PUT Editar perfil — requiere JWT (solo titular o administrador)
$app->put('/editarPerfil/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    $id      = (int)$args['id'];
    $authId  = getAuthUserId($request);
    $esAdmin = hasAuthPermission($request, 'MANAGE_USERS');

    if ($authId !== $id && !$esAdmin) {
        return errorResponse($response, 'No tienes permisos para modificar otro perfil.', 403);
    }

    $reqTipoPerfil = $request->getParam('tipoPerfil');
    $perfilNorm    = trim((string)$reqTipoPerfil);
    if (!$esAdmin) {
        // Evitar que un usuario no administrador cambie su propio tipoPerfil (ej. Postulante -> Estudiante/Docente)
        $reqTipoPerfil = null;
    } elseif ($perfilNorm === 'Dueño' && !isAuthOwner($request)) {
        $reqTipoPerfil = null;
    }

    $datos = [
        'nombre'        => $request->getParam('nombre'),
        'apellido'      => $request->getParam('apellido'),
        'fNac'          => $request->getParam('fNac'),
        'email'         => $request->getParam('email'),
        'password'      => $request->getParam('password'),
        'fotoPerfil'    => $request->getParam('fotoPerfil'),
        'celular'       => $request->getParam('celular'),
        'tipoPerfil'    => $reqTipoPerfil,
        'descripcion'   => $request->getParam('descripcion'),
        'trayectoria'   => $request->getParam('trayectoria'),
        'idCiudad'      => $request->getParam('idCiudad'),
        'idUniversidad' => $request->getParam('idUniversidad'),
        'idCarrera'     => $request->getParam('idCarrera'),
    ];

    try {
        $modificado = UsuarioService::getInstance()->actualizarUsuario($id, $datos);
        if ($modificado) {
            return jsonResponse($response, ['mensaje' => 'Usuario modificado.']);
        }
        return errorResponse($response, 'No se pudo modificar el usuario.', 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al actualizar el perfil.', 500, $e);
    }
})->add(new AuthMiddleware());

// DELETE Baja lógica de usuario — requiere JWT (solo titular o administrador)
$app->delete('/usuarios/delete/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    $id     = (int)$args['id'];
    $authId = getAuthUserId($request);

    if ($authId !== $id && !hasAuthPermission($request, 'MANAGE_USERS')) {
        return errorResponse($response, 'No tienes permisos para dar de baja esta cuenta.', 403);
    }

    try {
        $eliminado = UsuarioService::getInstance()->eliminarUsuario($id, $authId);
        if ($eliminado) {
            return jsonResponse($response, ['mensaje' => 'Usuario dado de baja correctamente.']);
        }
        return errorResponse($response, 'No existe usuario activo con este ID.', 404);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al dar de baja el usuario.', 500, $e);
    }
})->add(new AuthMiddleware());

