<?php
class JWTService {
    private static ?string $secret = null;

    public static function resetSecretCache(): void {
        self::$secret = null;
    }

    private static function cargarDotEnv(string $path): array {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $vars = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1));
            $len = strlen($v);
            if ($len >= 2 && (($v[0] === '"' && $v[$len - 1] === '"') || ($v[0] === "'" && $v[$len - 1] === "'"))) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '') {
                $vars[$k] = $v;
            }
        }
        return $vars;
    }

    private static function getSecret(): string {
        if (self::$secret !== null) {
            return self::$secret;
        }

        $candidates = [
            getenv('JWT_SECRET'),
            $_ENV['JWT_SECRET'] ?? null,
            $_SERVER['JWT_SECRET'] ?? null,
        ];

        foreach ($candidates as $val) {
            if (is_string($val) && trim($val) !== '') {
                self::$secret = trim($val);
                return self::$secret;
            }
        }

        $dotEnv = self::cargarDotEnv(__DIR__ . '/../../.env');
        if (!empty($dotEnv['JWT_SECRET']) && trim((string)$dotEnv['JWT_SECRET']) !== '') {
            self::$secret = trim((string)$dotEnv['JWT_SECRET']);
            return self::$secret;
        }

        $dbCfgPath = __DIR__ . '/../config/db-config.php';
        if (is_file($dbCfgPath)) {
            $cfg = require $dbCfgPath;
            if (is_array($cfg) && !empty($cfg['JWT_SECRET']) && trim((string)$cfg['JWT_SECRET']) !== '') {
                self::$secret = trim((string)$cfg['JWT_SECRET']);
                return self::$secret;
            }
        }

        throw new RuntimeException('JWT_SECRET no configurado. Defínalo en variables de entorno, api/.env o api/src/config/db-config.php.');
    }

    /**
     * Genera un token JWT firmado para un usuario.
     * @param array $payload Datos a codificar (idUsuario, email, tipoPerfil, rol)
     * @param int $exp Duración en segundos (por defecto 30 días)
     * @return string
     */
    public static function generarToken(array $payload, int $exp = 2592000): string {
        $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload['iat'] = time();
        $payload['exp'] = time() + $exp;
        $payloadJson = json_encode($payload);

        $base64UrlHeader  = self::base64UrlEncode($header);
        $base64UrlPayload = self::base64UrlEncode($payloadJson);

        $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, self::getSecret(), true);
        $base64UrlSignature = self::base64UrlEncode($signature);

        return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
    }

    /**
     * Valida y decodifica un token JWT.
     * @param string $token
     * @return array|null Retorna el payload decodificado o null si es inválido o expiró
     */
    public static function validarToken(string $token): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        list($base64UrlHeader, $base64UrlPayload, $base64UrlSignature) = $parts;

        $header = json_decode(self::base64UrlDecode($base64UrlHeader), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            return null;
        }

        $signature = self::base64UrlDecode($base64UrlSignature);
        $expectedSignature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, self::getSecret(), true);

        if (!hash_equals($signature, $expectedSignature)) {
            return null;
        }

        $payload = json_decode(self::base64UrlDecode($base64UrlPayload), true);
        if (!$payload || !isset($payload['exp']) || $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    private static function base64UrlEncode(string $data): string {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
    }

    private static function base64UrlDecode(string $data): string {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(str_replace(['-', '_'], ['+', '/'], $data));
    }
}
