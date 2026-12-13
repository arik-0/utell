<?php
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

require_once __DIR__ . '/../Services/IdiomaService.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';

// GET /idiomas — lista idiomas habilitados
$app->get('/idiomas', function(Request $request, Response $response) {
    try {
        return jsonResponse($response, IdiomaService::getInstance()->obtenerIdiomas());
    } catch (Exception $e) {
        return errorResponse($response, 'Error al consultar los idiomas.', 500, $e);
    }
});

// GET /idiomas/{codigo}/leyendas — devuelve diccionario dinámico de leyendas para el Observer UI
$app->get('/idiomas/{codigo:[a-zA-Z_-]+}/leyendas', function(Request $request, Response $response, array $args) {
    $codigo = strtolower(trim((string)$args['codigo']));
    try {
        $res = IdiomaService::getInstance()->cambiarIdioma($codigo);
        return jsonResponse($response, $res);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al cargar las leyendas del idioma.', 500, $e);
    }
});

// POST /idiomas — alta dinámica de nuevo idioma (RBAC)
$app->post('/idiomas', function(Request $request, Response $response) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos administrativos para registrar idiomas.', 403);
    }
    $codigo = strtolower(trim((string)($request->getParam('codigo') ?? '')));
    $nombre = trim((string)($request->getParam('nombre') ?? ''));
    if ($codigo === '' || $nombre === '') {
        return errorResponse($response, 'codigo y nombre son obligatorios.', 400);
    }
    try {
        $id = IdiomaService::getInstance()->crearIdioma($codigo, $nombre);
        return jsonResponse($response, ['success' => true, 'idIdioma' => $id, 'codigo' => $codigo], 201);
    } catch (Exception $e) {
        return errorResponse($response, 'No se pudo crear el idioma (posible código duplicado).', 400, $e);
    }
})->add(new AuthMiddleware());

// POST /idiomas/{codigo}/leyendas — alta/actualización dinámica de leyenda (RBAC)
$app->post('/idiomas/{codigo:[a-zA-Z_-]+}/leyendas', function(Request $request, Response $response, array $args) {
    if (!hasAuthPermission($request, 'RBAC_COMPOSITE_ADMIN')) {
        return errorResponse($response, 'Se requieren permisos administrativos para editar leyendas.', 403);
    }
    $codigo = strtolower(trim((string)$args['codigo']));
    $clave  = trim((string)($request->getParam('clave') ?? ''));
    $texto  = trim((string)($request->getParam('texto') ?? ''));
    if ($clave === '' || $texto === '') {
        return errorResponse($response, 'clave y texto son obligatorios.', 400);
    }
    try {
        $ok = IdiomaService::getInstance()->guardarLeyenda($codigo, $clave, $texto);
        return jsonResponse($response, ['success' => $ok, 'codigo' => $codigo, 'clave' => $clave]);
    } catch (DomainException $e) {
        return errorResponse($response, $e->getMessage(), 404);
    } catch (Exception $e) {
        return errorResponse($response, 'Error al guardar la leyenda.', 500, $e);
    }
})->add(new AuthMiddleware());
