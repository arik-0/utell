<?php
/**
 * ============================================================================
 * A01 — INSTALADOR AUTOMATIZADO DE U-TELL (CLI)
 * ============================================================================
 * Instala y configura con mínima interacción:
 *   1. Verificación de PHP >= 8.0 y extensiones requeridas.
 *   2. Generación automática de api/.env con claves JWT_SECRET y APP_CRYPTO_KEY.
 *   3. Verificación de dependencias Composer (api/vendor/autoload.php).
 *   4. Creación de base de datos e importación de 01_schema.sql y 02_seed.sql.
 *   5. Inicialización de Dígitos Verificadores DVH/DVV (T08).
 *   6. Ejecución de verificación automatizada (api/tests/PruebasSoftwareUAI.php).
 *
 * Uso:
 *   php install.php
 *   php install.php --non-interactive --host=localhost --user=root --pass= --db=u-tell
 * ============================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ejecute el instalador desde consola: php install.php\n");
}

$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--') === 0) {
        $kv = explode('=', substr($arg, 2), 2);
        $args[$kv[0]] = $kv[1] ?? true;
    }
}
$nonInteractive = isset($args['non-interactive']);

$leer = static function(string $prompt, string $default = '') use ($nonInteractive): string {
    if ($nonInteractive) {
        return $default;
    }
    echo $prompt . ($default !== '' ? " [{$default}]" : '') . ': ';
    $line = fgets(STDIN);
    $val  = $line !== false ? trim($line) : '';
    return $val !== '' ? $val : $default;
};

echo "================================================================================\n";
echo " U-TELL — INSTALADOR AUTOMATIZADO DEL SISTEMA (PUNTO A01 — CARPETA MODELO)\n";
echo "================================================================================\n\n";

// 1. Verificar versión PHP y extensiones
echo "[1/6] Verificando entorno PHP...\n";
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    fwrite(STDERR, "ERROR: Se requiere PHP 8.0 o superior. Versión actual: " . PHP_VERSION . "\n");
    exit(1);
}
foreach (['pdo_mysql', 'openssl', 'dom', 'mbstring'] as $ext) {
    if (!extension_loaded($ext)) {
        fwrite(STDERR, "ERROR: Falta la extensión PHP requerida: {$ext}\n");
        exit(1);
    }
}
echo "      OK: PHP " . PHP_VERSION . " y extensiones requeridas activas.\n\n";

// 2. Verificar/generar api/.env
echo "[2/6] Configurando archivo api/.env...\n";
$envPath = __DIR__ . '/api/.env';
if (!is_file($envPath)) {
    $jwtSecret = bin2hex(random_bytes(32));
    $cryptoKey = bin2hex(random_bytes(32));
    $appUrl    = $args['app-url'] ?? $leer('URL del Frontend SPA', 'http://localhost:5173');
    $envBody   = "# Generado automáticamente por install.php\n"
        . "APP_URL={$appUrl}\n"
        . "JWT_SECRET={$jwtSecret}\n"
        . "APP_CRYPTO_KEY={$cryptoKey}\n";
    file_put_contents($envPath, $envBody);
    echo "      OK: api/.env creado con claves criptográficas aleatorias.\n\n";
} else {
    echo "      OK: api/.env ya existe (se conservan credenciales actuales).\n\n";
}

// 3. Verificar dependencias Composer
echo "[3/6] Verificando librerías de terceros (api/vendor)...\n";
$autoload = __DIR__ . '/api/vendor/autoload.php';
if (!is_file($autoload)) {
    echo "      Ejecutando composer install en api/...\n";
    passthru('composer install --no-dev --working-dir=' . escapeshellarg(__DIR__ . '/api'), $compExit);
    if ($compExit !== 0 || !is_file($autoload)) {
        fwrite(STDERR, "ERROR: No se pudieron instalar las dependencias Composer.\n");
        exit(1);
    }
}
echo "      OK: Dependencias PHP disponibles.\n\n";

// 4. Crear BD e importar 01_schema.sql + 02_seed.sql
echo "[4/6] Instalando esquema relacional y datos semilla en MySQL...\n";
$dbHost = (string)($args['host'] ?? $leer('Host MySQL', 'localhost'));
$dbPort = (string)($args['port'] ?? $leer('Puerto MySQL', '3306'));
$dbUser = (string)($args['user'] ?? $leer('Usuario MySQL', 'root'));
$dbPass = isset($args['pass']) ? (string)$args['pass'] : $leer('Contraseña MySQL (Enter si vacía)', '');
$dbName = (string)($args['db']   ?? $leer('Nombre de base de datos', 'u-tell'));

try {
    $pdoServer = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $dbSafe = str_replace('`', '', $dbName);
    $pdoServer->exec("CREATE DATABASE IF NOT EXISTS `{$dbSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdoServer->exec("USE `{$dbSafe}`");

    foreach ([__DIR__ . '/database/01_schema.sql', __DIR__ . '/database/02_seed.sql'] as $sqlFile) {
        if (!is_file($sqlFile)) {
            throw new RuntimeException("No se encontró {$sqlFile}");
        }
        $pdoServer->exec((string)file_get_contents($sqlFile));
        echo "      Importado: " . basename($sqlFile) . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR MySQL: " . $e->getMessage() . "\n");
    exit(1);
}
echo "\n";

// 5. Inicializar DVH/DVV (T08)
echo "[5/6] Inicializando Dígitos Verificadores (DVH/DVV)...\n";
putenv("DB_HOST={$dbHost}");
putenv("DB_PORT={$dbPort}");
putenv("DB_USER={$dbUser}");
putenv("DB_PASS={$dbPass}");
putenv("DB_NAME={$dbName}");
require_once __DIR__ . '/api/src/Services/IntegridadService.php';
$resDv = IntegridadService::getInstance()->recalcularTodo(null);
echo "      OK: Tablas protegidas con DVH/DVV (" . implode(', ', array_keys($resDv['tablas'])) . ").\n\n";

// 6. Ejecutar suite de verificación
echo "[6/6] Ejecutando suite de pruebas del sistema...\n";
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/api/tests/PruebasSoftwareUAI.php'), $testExit);
if ($testExit !== 0) {
    fwrite(STDERR, "ADVERTENCIA: La suite de pruebas finalizó con código {$testExit}.\n");
    exit($testExit);
}

echo "\nInstalación de U-Tell completada con éxito.\n";
exit(0);
