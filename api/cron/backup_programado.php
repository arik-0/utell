<?php
/**
 * T07 — Script CLI de respaldo periódico automático con rotación GFS (Grandfather-Father-Son).
 *
 * Uso:
 *   php api/cron/backup_programado.php
 *   php api/cron/backup_programado.php --tipo=diario
 *   php api/cron/backup_programado.php --tipo=semanal
 *   php api/cron/backup_programado.php --tipo=mensual
 *   php api/cron/backup_programado.php --dry-run
 *
 * Ejemplo Cron / AlwaysData Scheduled Tasks (diario 03:00 AM):
 *   php /home/utell/www/cron/backup_programado.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Este script solo puede ejecutarse desde CLI / Cron.']);
    exit(1);
}

$retencionGfs = [
    'diario'  => 7,
    'semanal' => 4,
    'mensual' => 12,
];

$tipoForzado = null;
$dryRun      = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif (strpos($arg, '--tipo=') === 0) {
        $tipoForzado = strtolower(trim(substr($arg, 7)));
    } else {
        fwrite(STDERR, "[ERROR] Argumento no reconocido: {$arg}\n");
        fwrite(STDERR, "Uso: php backup_programado.php [--tipo=diario|semanal|mensual] [--dry-run]\n");
        exit(1);
    }
}

if ($tipoForzado !== null && !array_key_exists($tipoForzado, $retencionGfs)) {
    fwrite(STDERR, "[ERROR] Tipo inválido '{$tipoForzado}'. Valores permitidos: diario, semanal, mensual.\n");
    exit(1);
}

if ($tipoForzado !== null) {
    $tier = $tipoForzado;
} else {
    $diaMes    = (int)date('j');
    $diaSemana = (int)date('N'); // 1 (lunes) .. 7 (domingo)
    if ($diaMes === 1) {
        $tier = 'mensual';
    } elseif ($diaSemana === 7) {
        $tier = 'semanal';
    } else {
        $tier = 'diario';
    }
}

$limiteRetencion = $retencionGfs[$tier];
$baseBackupsDir  = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
$tierDir         = $baseBackupsDir . DIRECTORY_SEPARATOR . $tier;
$timestamp       = date('Ymd_His');
$nombreSql       = "utell_backup_{$tier}_{$timestamp}.sql";
$nombreSha       = "{$nombreSql}.sha256";
$rutaSql         = $tierDir . DIRECTORY_SEPARATOR . $nombreSql;
$rutaSha         = $tierDir . DIRECTORY_SEPARATOR . $nombreSha;

if ($dryRun) {
    $existentes = is_dir($tierDir) ? (glob($tierDir . DIRECTORY_SEPARATOR . '*.sql') ?: []) : [];
    echo "[DRY-RUN] Tier GFS seleccionado: {$tier} (retención máxima: {$limiteRetencion})\n";
    echo "[DRY-RUN] Destino previsto: {$rutaSql}\n";
    echo "[DRY-RUN] Verificador previsto: {$rutaSha}\n";
    echo "[DRY-RUN] Respaldos existentes en '{$tier}': " . count($existentes) . "\n";
    exit(0);
}

if (!is_dir($tierDir) && !@mkdir($tierDir, 0750, true) && !is_dir($tierDir)) {
    fwrite(STDERR, "[ERROR] No se pudo crear el directorio de respaldos: {$tierDir}\n");
    exit(1);
}

require_once dirname(__DIR__) . '/src/Repositories/BackupRepository.php';

try {
    $inicio = microtime(true);
    $repo   = new BackupRepository();
    $backup = $repo->generarBackupSql(null);

    if (@file_put_contents($rutaSql, $backup['contenidoSql'], LOCK_EX) === false) {
        throw new RuntimeException("No se pudo escribir el archivo SQL: {$rutaSql}");
    }

    $lineaSha = "{$backup['sha256']}  {$nombreSql}\n";
    if (@file_put_contents($rutaSha, $lineaSha, LOCK_EX) === false) {
        @unlink($rutaSql);
        throw new RuntimeException("No se pudo escribir el archivo SHA-256: {$rutaSha}");
    }

    // Rotación GFS: ordenar del más nuevo al más viejo y eliminar excedentes
    $archivosSql = glob($tierDir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    usort($archivosSql, static function (string $a, string $b): int {
        $cmp = filemtime($b) <=> filemtime($a);
        return $cmp !== 0 ? $cmp : strcmp(basename($b), basename($a));
    });

    $eliminados = 0;
    if (count($archivosSql) > $limiteRetencion) {
        foreach (array_slice($archivosSql, $limiteRetencion) as $viejoSql) {
            if (@unlink($viejoSql)) {
                $eliminados++;
            }
            $viejoSha = $viejoSql . '.sha256';
            if (is_file($viejoSha)) {
                @unlink($viejoSha);
            }
        }
    }

    $duracionMs = (int)round((microtime(true) - $inicio) * 1000);
    $kb         = number_format($backup['tamanioBytes'] / 1024, 2, '.', '');
    $conservados = min(count($archivosSql), $limiteRetencion);

    echo "[OK] Respaldo periódico GFS completado en {$duracionMs} ms\n";
    echo "  Tier:        {$tier} (retención: {$limiteRetencion})\n";
    echo "  Archivo:     {$rutaSql} ({$kb} KB)\n";
    echo "  Tablas:      {$backup['totalTablas']} | Registros: {$backup['totalRegistros']}\n";
    echo "  SHA-256:     {$backup['sha256']}\n";
    echo "  Rotación:    {$conservados} conservados | {$eliminados} eliminados\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Falló el respaldo periódico GFS: {$e->getMessage()}\n");
    exit(1);
}
