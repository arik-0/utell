<?php
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

if (!function_exists('jsonResponse')) {
    function jsonResponse(Response $response, $data, int $status = 200): Response {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}

if (!function_exists('errorResponse')) {
    /**
     * Devuelve un error JSON estandarizado compatible con el frontend (`error.text` y `mensaje`),
     * ocultando detalles internos de SQL/servidor ante fallos 5xx.
     */
    function errorResponse(Response $response, string $mensajePublico, int $status = 400, ?Throwable $ex = null): Response {
        if ($ex !== null) {
            error_log(sprintf('[U-Tell API %d] %s — %s', $status, $mensajePublico, $ex->getMessage()));
            if ($status >= 500) {
                try {
                    require_once __DIR__ . '/../Services/SerializacionService.php';
                    SerializacionService::getInstance()->serializarExcepcion($ex, ['status' => $status, 'mensajePublico' => $mensajePublico]);
                } catch (Throwable $ignored) {}
            }
        }
        return jsonResponse($response, [
            'error'   => ['text' => $mensajePublico],
            'mensaje' => $mensajePublico,
        ], $status);
    }
}

if (!function_exists('getAuthPayload')) {
    function getAuthPayload(Request $request): array {
        $payload = $request->getAttribute('jwtPayload');
        return is_array($payload) ? $payload : [];
    }
}

if (!function_exists('getAuthUserId')) {
    function getAuthUserId(Request $request): int {
        $payload = getAuthPayload($request);
        return isset($payload['idUsuario']) ? (int)$payload['idUsuario'] : 0;
    }
}

if (!function_exists('isAuthOwner')) {
    function isAuthOwner(Request $request): bool {
        $payload   = getAuthPayload($request);
        $rolId     = (int)($payload['idRol'] ?? 0);
        $perfil    = trim((string)($payload['tipoPerfil'] ?? ''));
        $nombreRol = trim((string)($payload['nombreRol'] ?? ''));
        return $perfil === 'Dueño' || $nombreRol === 'Dueño' || $rolId === 7;
    }
}

if (!function_exists('isAuthAdmin')) {
    function isAuthAdmin(Request $request): bool {
        if (isAuthOwner($request)) {
            return true;
        }
        $payload = getAuthPayload($request);
        $rolId   = (int)($payload['idRol'] ?? 0);
        $perfil  = trim((string)($payload['tipoPerfil'] ?? ''));
        return $rolId === 1 || $perfil === 'Administrador';
    }
}

if (!function_exists('isAuthAdminOrMod')) {
    function isAuthAdminOrMod(Request $request): bool {
        if (isAuthOwner($request)) {
            return true;
        }
        $payload = getAuthPayload($request);
        $rolId   = (int)($payload['idRol'] ?? 0);
        $perfil  = trim((string)($payload['tipoPerfil'] ?? ''));
        return in_array($rolId, [1, 3], true)
            || in_array($perfil, ['Administrador', 'Moderador'], true);
    }
}

if (!function_exists('isAuthStaff')) {
    function isAuthStaff(Request $request): bool {
        if (isAuthOwner($request)) {
            return true;
        }
        $payload = getAuthPayload($request);
        $rolId   = (int)($payload['idRol'] ?? 0);
        $perfil  = trim((string)($payload['tipoPerfil'] ?? ''));
        return in_array($rolId, [1, 3, 5, 6], true)
            || in_array($perfil, ['Administrador', 'Moderador', 'Universidad', 'Institución', 'Docente'], true);
    }
}

if (!function_exists('getClientIp')) {
    function getClientIp(): ?string {
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }
}

if (!function_exists('hasAuthPermission')) {
    /**
     * Evalúa autorización RBAC real contra el árbol Composite (SeguridadService::tienePermiso).
     * Para cuentas institucionales directas de tabla `universidades`, habilita únicamente
     * permisos institucionales acotados sin colisión con IDs de `usuarios`.
     */
    function hasAuthPermission(Request $request, string $codigoAccion): bool {
        static $cache = [];
        $payload = getAuthPayload($request);
        $userId  = getAuthUserId($request);
        if ($userId <= 0) {
            return false;
        }

        if (!empty($payload['esUniversidadDirecta'])) {
            $permisosUni = [
                'POST_CREATE',
                'POST_REPLY',
                'SEND_DIRECT_MESSAGE',
                'VIEW_INSTITUTION_METRICS',
                'OFFICIAL_BADGE',
            ];
            return in_array($codigoAccion, $permisosUni, true);
        }

        $key = $userId . ':' . $codigoAccion;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        require_once __DIR__ . '/../Services/SeguridadService.php';
        $ok = SeguridadService::getInstance()->tienePermiso($userId, $codigoAccion);
        $cache[$key] = $ok;
        return $ok;
    }
}
