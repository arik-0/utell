<?php
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

require_once __DIR__ . '/../Services/SeguridadService.php';
require_once __DIR__ . '/../Services/IntegridadService.php';
require_once __DIR__ . '/../Services/SerializacionService.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';

// GET Permisos de un usuario (requiere JWT: propio usuario o staff autorizado)
$app->get('/usuarios/{id:[0-9]+}/permisos', function(Request $request, Response $response, array $args) {
    $idUsuario = (int)$args['id'];
    if (getAuthUserId($request) !== $idUsuario && !hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'No autorizado para consultar los permisos de otro usuario.', 403);
    }
    try {
        $svc      = SeguridadService::getInstance();
        $permisos = $svc->obtenerPermisosUsuario($idUsuario);
        $grupos   = $svc->obtenerGruposUsuario($idUsuario);
        $esDueno  = $svc->esUsuarioDueno($idUsuario);
        return jsonResponse($response, [
            'idUsuario' => $idUsuario,
            'permisos'  => $permisos,
            'grupos'    => $grupos,
            'esDueno'   => $esDueno,
        ]);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar los permisos del usuario.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Roles
$app->get('/roles', function(Request $request, Response $response) {
    try {
        return jsonResponse($response, SeguridadService::getInstance()->obtenerRoles());
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar los roles.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Crear Rol
$app->post('/roles', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para crear roles.', 403);
    }
    $nombreRol = trim((string)($request->getParam('nombreRol') ?? ''));
    if ($nombreRol === '') {
        return errorResponse($response, 'El nombreRol es obligatorio.', 400);
    }
    try {
        $id = SeguridadService::getInstance()->crearRol($nombreRol, getAuthUserId($request));
        return jsonResponse($response, ['success' => true, 'idRol' => $id, 'mensaje' => 'Rol creado exitosamente.'], 201);
    } catch (Exception $e) {
        return errorResponse($response, 'No se pudo crear el rol (posible nombre duplicado).', 400, $e);
    }
})->add(new AuthMiddleware());

// PUT Modificar Rol
$app->put('/roles/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para modificar roles.', 403);
    }
    $idRol     = (int)$args['id'];
    $nombreRol = trim((string)($request->getParam('nombreRol') ?? ''));
    if ($idRol <= 0 || $nombreRol === '') {
        return errorResponse($response, 'ID y nombreRol son obligatorios.', 400);
    }
    try {
        $ok = SeguridadService::getInstance()->actualizarRol($idRol, $nombreRol, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Rol actualizado.']);
        }
        return errorResponse($response, 'Rol no encontrado.', 404);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al modificar el rol.', 400, $e);
    }
})->add(new AuthMiddleware());

// DELETE Eliminar Rol
$app->delete('/roles/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para eliminar roles.', 403);
    }
    $idRol = (int)$args['id'];
    try {
        $ok = SeguridadService::getInstance()->eliminarRol($idRol, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Rol eliminado.']);
        }
        return errorResponse($response, 'Rol no encontrado.', 404);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'No se pudo eliminar el rol porque hay usuarios asignados a él.', 400, $e);
    }
})->add(new AuthMiddleware());

// GET Catálogo de permisos atómicos
$app->get('/permisos', function(Request $request, Response $response) {
    try {
        return jsonResponse($response, SeguridadService::getInstance()->obtenerPermisosCatalogo());
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar el catálogo de permisos.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Crear permiso atómico
$app->post('/permisos', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para crear permisos.', 403);
    }
    $nombre       = trim((string)($request->getParam('nombre') ?? ''));
    $codigoAccion = trim((string)($request->getParam('codigoAccion') ?? ''));
    if ($nombre === '' || $codigoAccion === '') {
        return errorResponse($response, 'nombre y codigoAccion son obligatorios.', 400);
    }
    try {
        $id = SeguridadService::getInstance()->crearPermiso($nombre, $codigoAccion, getAuthUserId($request));
        return jsonResponse($response, ['success' => true, 'idPermiso' => $id, 'mensaje' => 'Permiso creado exitosamente.'], 201);
    } catch (Exception $e) {
        return errorResponse($response, 'No se pudo crear el permiso (posible código duplicado).', 400, $e);
    }
})->add(new AuthMiddleware());

// PUT Modificar permiso atómico
$app->put('/permisos/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para modificar permisos.', 403);
    }
    $idPermiso    = (int)$args['id'];
    $nombre       = trim((string)($request->getParam('nombre') ?? ''));
    $codigoAccion = trim((string)($request->getParam('codigoAccion') ?? ''));
    if ($idPermiso <= 0 || $nombre === '' || $codigoAccion === '') {
        return errorResponse($response, 'ID, nombre y codigoAccion son obligatorios.', 400);
    }
    try {
        $ok = SeguridadService::getInstance()->actualizarPermiso($idPermiso, $nombre, $codigoAccion, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Permiso actualizado.']);
        }
        return errorResponse($response, 'Permiso no encontrado.', 404);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al actualizar el permiso.', 400, $e);
    }
})->add(new AuthMiddleware());

// DELETE Eliminar permiso atómico
$app->delete('/permisos/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para eliminar permisos.', 403);
    }
    $idPermiso = (int)$args['id'];
    try {
        $ok = SeguridadService::getInstance()->eliminarPermiso($idPermiso, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Permiso eliminado.']);
        }
        return errorResponse($response, 'Permiso no encontrado.', 404);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'No se pudo eliminar el permiso.', 400, $e);
    }
})->add(new AuthMiddleware());

// GET Grupos de permiso con sus permisos y cantidad de usuarios
$app->get('/grupos-permiso', function(Request $request, Response $response) {
    try {
        return jsonResponse($response, SeguridadService::getInstance()->obtenerGruposPermiso());
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar los grupos de permiso.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Crear grupo de permisos
$app->post('/grupos-permiso', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para gestionar grupos.', 403);
    }
    $nombre       = trim((string)($request->getParam('nombre') ?? ''));
    $descripcion  = trim((string)($request->getParam('descripcion') ?? ''));
    $permisos     = $request->getParam('permisos') ?? [];
    $idGrupoPadre = $request->getParam('idGrupoPadre') ? (int)$request->getParam('idGrupoPadre') : null;
    if ($nombre === '') {
        return errorResponse($response, 'El nombre del grupo es obligatorio.', 400);
    }
    try {
        $grupo = SeguridadService::getInstance()->crearGrupoPermiso($nombre, $descripcion, is_array($permisos) ? $permisos : [], getAuthUserId($request), $idGrupoPadre);
        return jsonResponse($response, ['success' => true, 'grupo' => $grupo], 201);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al crear el grupo de permisos.', 500, $e);
    }
})->add(new AuthMiddleware());

// PUT Modificar grupo de permisos
$app->put('/grupos-permiso/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para modificar grupos.', 403);
    }
    $idGrupo      = (int)$args['id'];
    $nombre       = trim((string)($request->getParam('nombre') ?? ''));
    $descripcion  = trim((string)($request->getParam('descripcion') ?? ''));
    $permisos     = $request->getParam('permisos') ?? [];
    $idGrupoPadre = $request->getParam('idGrupoPadre') ? (int)$request->getParam('idGrupoPadre') : null;
    if ($idGrupo <= 0 || $nombre === '') {
        return errorResponse($response, 'ID y nombre del grupo son obligatorios.', 400);
    }
    try {
        $ok = SeguridadService::getInstance()->actualizarGrupoPermiso($idGrupo, $nombre, $descripcion, is_array($permisos) ? $permisos : [], getAuthUserId($request), $idGrupoPadre);
        return jsonResponse($response, ['success' => $ok, 'mensaje' => 'Grupo de permisos actualizado.']);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al modificar el grupo de permisos.', 500, $e);
    }
})->add(new AuthMiddleware());

// DELETE Eliminar grupo de permisos
$app->delete('/grupos-permiso/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para eliminar grupos.', 403);
    }
    $idGrupo = (int)$args['id'];
    try {
        $ok = SeguridadService::getInstance()->eliminarGrupoPermiso($idGrupo, getAuthUserId($request));
        return jsonResponse($response, ['success' => $ok, 'mensaje' => 'Grupo de permisos eliminado.']);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al eliminar el grupo de permisos.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Asignar grupo de permiso a usuario (acumula múltiples grupos por usuario)
$app->post('/usuarios/{id:[0-9]+}/grupos', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'MANAGE_USERS')) {
        return errorResponse($response, 'Se requieren permisos de administrador para asignar grupos.', 403);
    }

    $idUsuario      = (int)$args['id'];
    $idGrupoPermiso = (int)($request->getParam('idGrupoPermiso') ?? 0);
    if ($idGrupoPermiso <= 0) {
        return errorResponse($response, 'Parámetro requerido: idGrupoPermiso.', 400);
    }

    try {
        $ok = SeguridadService::getInstance()->asignarGrupo($idUsuario, $idGrupoPermiso, getAuthUserId($request));
        return jsonResponse($response, ['success' => $ok, 'mensaje' => 'Grupo de permiso asignado.']);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al asignar el grupo de permiso.', 500, $e);
    }
})->add(new AuthMiddleware());

// DELETE Desvincular un grupo de permiso de un usuario (mantiene sus demás grupos)
$app->delete('/usuarios/{id:[0-9]+}/grupos/{idGrupo:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'MANAGE_USERS')) {
        return errorResponse($response, 'Se requieren permisos de administrador para desvincular grupos.', 403);
    }

    $idUsuario      = (int)$args['id'];
    $idGrupoPermiso = (int)$args['idGrupo'];

    try {
        $ok = SeguridadService::getInstance()->revocarGrupo($idUsuario, $idGrupoPermiso, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Grupo desvinculado del usuario.']);
        }
        return errorResponse($response, 'El usuario no pertenecía a ese grupo.', 404);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al desvincular el grupo de permiso.', 500, $e);
    }
})->add(new AuthMiddleware());

// PUT Asignar rol a usuario
$app->put('/usuarios/{id:[0-9]+}/rol', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'MANAGE_USERS')) {
        return errorResponse($response, 'Se requieren permisos de administrador para cambiar roles.', 403);
    }

    $idUsuario = (int)$args['id'];
    $idRol     = (int)($request->getParam('idRol') ?? 0);
    if ($idRol <= 0) {
        return errorResponse($response, 'Parámetro requerido: idRol.', 400);
    }

    try {
        $ok = SeguridadService::getInstance()->cambiarRolUsuario($idUsuario, $idRol, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Rol actualizado exitosamente.']);
        }
        return errorResponse($response, 'No se pudo actualizar el rol.', 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 403);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al actualizar el rol del usuario.', 500, $e);
    }
})->add(new AuthMiddleware());

// PUT Cambiar estado de cuenta
$app->put('/usuarios/{id:[0-9]+}/estado', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'Se requieren permisos administrativos para modificar estados de cuenta.', 403);
    }

    $idUsuario = (int)$args['id'];
    $accion    = trim((string)($request->getParam('accion') ?? 'bloquear'));
    try {
        $ok = SeguridadService::getInstance()->cambiarEstadoUsuario($idUsuario, $accion, getAuthUserId($request));
        return jsonResponse($response, ['success' => $ok, 'mensaje' => 'Estado de cuenta actualizado.']);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al actualizar el estado de la cuenta.', 500, $e);
    }
})->add(new AuthMiddleware());

// PUT Resetear clave de usuario administrativamente
$app->put('/usuarios/{id:[0-9]+}/reset-clave', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'MANAGE_USERS')) {
        return errorResponse($response, 'Se requieren permisos de administrador para resetear contraseñas.', 403);
    }

    $idUsuario  = (int)$args['id'];
    $nuevaClave = trim((string)($request->getParam('nuevaClave') ?? ''));
    if (strlen($nuevaClave) < 6) {
        return errorResponse($response, 'La nueva contraseña debe tener al menos 6 caracteres.', 400);
    }

    try {
        $ok = SeguridadService::getInstance()->resetearClaveUsuario($idUsuario, $nuevaClave, getAuthUserId($request));
        return jsonResponse($response, ['success' => $ok, 'mensaje' => 'Contraseña reseteada correctamente.']);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 403);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al resetear la contraseña.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Moderación de publicaciones
$app->post('/moderacion/publicacion', function(Request $request, Response $response) {
    $idModerador   = getAuthUserId($request);
    $idPublicacion = (int)($request->getParam('idPublicacion') ?? 0);
    $accion        = (string)($request->getParam('accion') ?? 'cerrar');
    $motivo        = $request->getParam('motivo');

    if ($idModerador <= 0 || $idPublicacion <= 0) {
        return errorResponse($response, 'Parámetro requerido: idPublicacion.', 400);
    }

    try {
        $resultado = SeguridadService::getInstance()->moderarPublicacion($idModerador, $idPublicacion, $accion, $motivo);
        return jsonResponse($response, $resultado);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 403);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al moderar la publicación.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Publicaciones para moderación
$app->get('/moderacion/publicaciones', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'Acceso restringido al equipo de moderación.', 403);
    }

    try {
        $posts = SeguridadService::getInstance()->obtenerPublicacionesModerables();
        return jsonResponse($response, $posts);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar publicaciones para moderación.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Listado de usuarios para panel de administración
$app->get('/moderacion/usuarios', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'Acceso restringido a administradores y moderadores.', 403);
    }

    try {
        $usuarios = SeguridadService::getInstance()->obtenerUsuariosAdmin();
        return jsonResponse($response, $usuarios);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar usuarios para administración.', 500, $e);
    }
})->add(new AuthMiddleware());

// PUT Editar datos completos de un usuario desde administración (ABM Usuarios)
$app->put('/moderacion/usuarios/{id:[0-9]+}', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'MANAGE_USERS')) {
        return errorResponse($response, 'Se requieren permisos de administrador para modificar usuarios.', 403);
    }
    $idUsuario = (int)$args['id'];
    $datos     = (array)($request->getParsedBody() ?: []);
    try {
        $ok = SeguridadService::getInstance()->actualizarUsuarioAdmin($idUsuario, $datos, getAuthUserId($request));
        if ($ok) {
            return jsonResponse($response, ['success' => true, 'mensaje' => 'Usuario actualizado correctamente.']);
        }
        return errorResponse($response, 'Usuario no encontrado.', 404);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 403);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al modificar el usuario (verifique que el email no esté duplicado).', 400, $e);
    }
})->add(new AuthMiddleware());

// GET Registro de auditoría transversal
$app->get('/moderacion/auditoria', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'Acceso restringido al registro de auditoría.', 403);
    }

    try {
        $logs = SeguridadService::getInstance()->obtenerLogsAuditoria();
        return jsonResponse($response, $logs);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar el registro de auditoría.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Recomponer estado anterior desde log de auditoría (T06b)
$app->post('/moderacion/auditoria/{id:[0-9]+}/recomponer', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos de administrador para recomponer estados.', 403);
    }

    $idLog = (int)$args['id'];
    try {
        $res = SeguridadService::getInstance()->recomponerDesdeAuditoria($idLog, getAuthUserId($request));
        return jsonResponse($response, $res);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (Exception $e) {
        return errorResponse($response, 'Error interno al recomponer el estado desde auditoría.', 500, $e);
    }
})->add(new AuthMiddleware());

// Helper de autorización para operaciones de Backup/Catálogo (T07)
if (!function_exists('autorizarOperacionBackup')) {
    function autorizarOperacionBackup(Request $request, bool $permitirRecuperacionBdVacia = false): bool {
        $rbacFallo = false;
        try {
            if (hasAuthPermission($request, 'SYSTEM_BACKUP')) {
                return true;
            }
        } catch (Throwable $e) {
            $rbacFallo = true;
        }

        if (!$permitirRecuperacionBdVacia) {
            return false;
        }

        $bdVacia = false;
        if (!$rbacFallo) {
            try {
                $pdo = db::getInstance()->getConnection();
                $cnt = (int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
                $bdVacia = ($cnt === 0);
            } catch (Throwable $e) {
                $bdVacia = true;
            }
        }

        if ($rbacFallo || $bdVacia) {
            $payload = getAuthPayload($request);
            $idRol   = (int)($payload['idRol'] ?? 0);
            return in_array($idRol, [1, 7], true);
        }

        return false;
    }
}

// GET Exportar Resguardo SQL (guarda archivo físico en catálogo manual + devuelve SQL)
$app->get('/moderacion/backup/exportar', function(Request $request, Response $response) {
    if (!autorizarOperacionBackup($request, false)) {
        return errorResponse($response, 'Se requieren permisos de administrador para generar resguardos.', 403);
    }

    try {
        $backup = SeguridadService::getInstance()->generarBackupSql(getAuthUserId($request), 'manual', true);
        return jsonResponse($response, $backup);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al generar el resguardo de base de datos.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Listar catálogo físico de respaldos en servidor (T07)
$app->get('/moderacion/backup/catalogo', function(Request $request, Response $response) {
    if (!autorizarOperacionBackup($request, true)) {
        return errorResponse($response, 'Se requieren permisos de administrador para consultar el catálogo de resguardos.', 403);
    }

    try {
        return jsonResponse($response, SeguridadService::getInstance()->listarCatalogoBackups());
    } catch (Throwable $e) {
        return errorResponse($response, 'Error al consultar el catálogo de resguardos.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Descargar respaldo específico desde el catálogo físico del servidor (T07)
$app->get('/moderacion/backup/catalogo/{tier:[a-z]+}/{archivo:[a-zA-Z0-9_.-]+}', function(Request $request, Response $response, array $args) {
    if (!autorizarOperacionBackup($request, true)) {
        return errorResponse($response, 'Se requieren permisos de administrador para descargar resguardos del catálogo.', 403);
    }

    try {
        $res = SeguridadService::getInstance()->obtenerBackupCatalogo((string)$args['tier'], (string)$args['archivo']);
        return jsonResponse($response, $res);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 404);
    } catch (Throwable $e) {
        return errorResponse($response, 'Error al leer el respaldo del catálogo.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Restaurar base de datos desde un archivo físico del catálogo del servidor (T07)
$app->post('/moderacion/backup/catalogo/restaurar', function(Request $request, Response $response) {
    if (!autorizarOperacionBackup($request, true)) {
        return errorResponse($response, 'Se requieren permisos de administrador para restaurar resguardos del catálogo.', 403);
    }

    $tier          = (string)($request->getParam('tier') ?? '');
    $nombreArchivo = (string)($request->getParam('nombreArchivo') ?? '');

    try {
        $res = SeguridadService::getInstance()->restaurarDesdeCatalogo($tier, $nombreArchivo, getAuthUserId($request));
        return jsonResponse($response, $res);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 422);
    } catch (Throwable $e) {
        return errorResponse($response, 'Error al restaurar desde el catálogo de resguardos.', 500, $e);
    }
})->add(new AuthMiddleware());

// DELETE Eliminar respaldo del catálogo y sus archivos físicos (T07)
$app->delete('/moderacion/backup/catalogo/{tier:[a-z]+}/{archivo:[a-zA-Z0-9_.-]+}', function(Request $request, Response $response, array $args) {
    if (!autorizarOperacionBackup($request, false)) {
        return errorResponse($response, 'Se requieren permisos de administrador para eliminar resguardos del catálogo.', 403);
    }

    try {
        $res = SeguridadService::getInstance()->eliminarBackupCatalogo((string)$args['tier'], (string)$args['archivo'], getAuthUserId($request));
        return jsonResponse($response, $res);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 404);
    } catch (Throwable $e) {
        return errorResponse($response, 'Error al eliminar el respaldo del catálogo.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Restaurar Resguardo SQL (T07 — con soporte de recuperación ante BD vacía para Dueño/Admin)
$app->post('/moderacion/backup/restaurar', function(Request $request, Response $response) {
    if (!autorizarOperacionBackup($request, true)) {
        return errorResponse($response, 'Se requieren permisos de administrador para restaurar resguardos.', 403);
    }

    $body           = $request->getParsedBody();
    $contenidoSql   = is_array($body) && array_key_exists('contenidoSql', $body)
        ? (string)$body['contenidoSql']
        : (string)($request->getParam('contenidoSql') ?? '');
    $sha256Esperado = is_array($body) && array_key_exists('sha256Esperado', $body)
        ? (string)$body['sha256Esperado']
        : (string)($request->getParam('sha256Esperado') ?? '');
    $nombreArchivo  = is_array($body) && array_key_exists('nombreArchivo', $body)
        ? (string)$body['nombreArchivo']
        : (string)($request->getParam('nombreArchivo') ?? '');

    try {
        $resultado = SeguridadService::getInstance()->restaurarBackupSql(
            $contenidoSql,
            $sha256Esperado !== '' ? $sha256Esperado : null,
            $nombreArchivo !== '' ? $nombreArchivo : null,
            getAuthUserId($request)
        );
        return jsonResponse($response, $resultado);
    } catch (InvalidArgumentException $e) {
        return errorResponse($response, $e->getMessage(), 400);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 422);
    } catch (Throwable $e) {
        return errorResponse($response, 'Error al restaurar la base de datos desde el archivo SQL.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Verificar integridad de base de datos (T08 — DVH/DVV previo al login)
$app->get('/seguridad/integridad', function(Request $request, Response $response) {
    try {
        $estado = IntegridadService::getInstance()->verificarIntegridadGlobal();
        return jsonResponse($response, $estado, $estado['integro'] ? 200 : 409);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al verificar la integridad de la base de datos.', 500, $e);
    }
});

// POST Recalcular Dígitos Verificadores DVH/DVV (T08)
$app->post('/seguridad/integridad/recalcular', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos administrativos para recalcular dígitos verificadores.', 403);
    }
    try {
        return jsonResponse($response, IntegridadService::getInstance()->recalcularTodo(getAuthUserId($request)));
    } catch (Exception $e) {
        return errorResponse($response, 'Error al recalcular dígitos verificadores.', 500, $e);
    }
})->add(new AuthMiddleware());

// GET Listar archivos serializados (A03)
$app->get('/moderacion/serializados', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'Acceso restringido al equipo de moderación.', 403);
    }
    try {
        return jsonResponse($response, SerializacionService::getInstance()->listarArchivos());
    } catch (Exception $e) {
        return errorResponse($response, 'Error al listar archivos serializados.', 500, $e);
    }
})->add(new AuthMiddleware());

// POST Generar archivo serializado de entidad o auditoría (A03)
$app->post('/moderacion/serializar', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'MODERATE_CONTENT')) {
        return errorResponse($response, 'Acceso restringido al equipo de moderación.', 403);
    }
    $tipo    = trim((string)($request->getParam('tipo') ?? 'AuditoriaSnapshot'));
    $formato = trim((string)($request->getParam('formato') ?? 'json'));
    $datos   = $request->getParam('datos');
    if (!is_array($datos)) {
        $datos = SeguridadService::getInstance()->obtenerLogsAuditoria();
    }
    try {
        $res = SerializacionService::getInstance()->serializarEntidad($tipo, $datos, $formato);
        return jsonResponse($response, ['success' => true] + $res, 201);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al serializar información.', 500, $e);
    }
})->add(new AuthMiddleware());
