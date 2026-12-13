<?php
/**
 * T03 — Servicio de Gestión de Encriptado (Patrón Singleton).
 * Combina cifrado simétrico autenticado AES-256-GCM para datos sensibles
 * con hashing irreversible Bcrypt (contraseñas) y sumas SHA-256.
 */
class CryptoService {
    private static ?CryptoService $instance = null;
    private static ?string $keyCache = null;

    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'enc:v1:';
    private const IV_LEN = 12;
    private const TAG_LEN = 16;

    private function __construct() {}
    private function __clone() {}

    public static function getInstance(): CryptoService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function resetKeyCache(): void {
        self::$keyCache = null;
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

    private static function obtenerClaveBinaria(): string {
        if (self::$keyCache !== null) {
            return self::$keyCache;
        }

        $dotEnv = self::cargarDotEnv(__DIR__ . '/../../.env');
        $dbCfgPath = __DIR__ . '/../config/db-config.php';
        $dbCfg = is_file($dbCfgPath) ? require $dbCfgPath : [];
        if (!is_array($dbCfg)) {
            $dbCfg = [];
        }

        foreach (['APP_CRYPTO_KEY', 'JWT_SECRET'] as $envKey) {
            $candidates = [
                getenv($envKey),
                $_ENV[$envKey] ?? null,
                $_SERVER[$envKey] ?? null,
                $dotEnv[$envKey] ?? null,
                $dbCfg[$envKey] ?? null,
            ];
            foreach ($candidates as $val) {
                if (is_string($val) && trim($val) !== '') {
                    self::$keyCache = hash('sha256', trim($val), true);
                    return self::$keyCache;
                }
            }
        }

        throw new RuntimeException('APP_CRYPTO_KEY o JWT_SECRET no configurado. Defínalo en entorno, api/.env o db-config.php.');
    }

    public function estaEncriptado(string $valor): bool {
        return strpos($valor, self::PREFIX) === 0;
    }

    public function encriptar(string $textoPlano): string {
        $iv = random_bytes(self::IV_LEN);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $textoPlano,
            self::CIPHER,
            self::obtenerClaveBinaria(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LEN
        );
        if ($ciphertext === false || strlen($tag) !== self::TAG_LEN) {
            throw new RuntimeException('No se pudo cifrar el dato sensible con AES-256-GCM.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    public function desencriptar(string $valor): string {
        if (!$this->estaEncriptado($valor)) {
            return $valor;
        }
        $raw = base64_decode(substr($valor, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < self::IV_LEN + self::TAG_LEN) {
            throw new RuntimeException('Formato de dato cifrado inválido o corrupto.');
        }
        $iv         = substr($raw, 0, self::IV_LEN);
        $tag        = substr($raw, self::IV_LEN, self::TAG_LEN);
        $ciphertext = substr($raw, self::IV_LEN + self::TAG_LEN);

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::obtenerClaveBinaria(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            ''
        );
        if ($plain === false) {
            throw new RuntimeException('Fallo de autenticación GCM: el dato cifrado fue alterado o la clave no coincide.');
        }
        return $plain;
    }

    public function hashearPassword(string $plano): string {
        return password_hash($plano, PASSWORD_BCRYPT);
    }

    public function verificarPassword(string $plano, string $hash): bool {
        return password_verify($plano, $hash);
    }

    public function calcularSha256(string $contenido): string {
        return hash('sha256', $contenido);
    }
}
