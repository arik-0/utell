<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/AuditoriaRepository.php';
require_once __DIR__ . '/../Services/IntegridadService.php';

/**
 * Repositorio dedicado al Resguardo y Verificación de Integridad (Punto T07).
 */
class BackupRepository {
    public const TIERS_VALIDOS = ['manual', 'diario', 'semanal', 'mensual'];
    public const LIMITE_MANUAL = 15;

    private $db = null;
    private string $baseBackupsDir;

    public function __construct($pdo = null, ?string $baseBackupsDir = null) {
        $this->db = $pdo;
        $this->baseBackupsDir = $baseBackupsDir !== null && $baseBackupsDir !== ''
            ? rtrim($baseBackupsDir, "/\\")
            : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups');
    }

    private function getDb() {
        if ($this->db === null) {
            $this->db = db::getInstance()->getConnection();
        }
        return $this->db;
    }

    public static function validarTier(string $tier): string {
        $tierNorm = strtolower(trim($tier));
        if (!in_array($tierNorm, self::TIERS_VALIDOS, true)) {
            throw new InvalidArgumentException("Nivel de respaldo inválido '{$tier}'. Valores permitidos: " . implode(', ', self::TIERS_VALIDOS) . '.');
        }
        return $tierNorm;
    }

    /**
     * Valida nivel y nombre de archivo contra path traversal.
     * @return array{0: string, 1: string, 2: string}
     */
    private function validarTierYArchivo(string $tier, string $nombreArchivo): array {
        $tierNorm = self::validarTier($tier);
        $archivoNorm = trim($nombreArchivo);
        if (
            $archivoNorm === ''
            || basename($archivoNorm) !== $archivoNorm
            || strpos($archivoNorm, '..') !== false
            || strpos($archivoNorm, '/') !== false
            || strpos($archivoNorm, '\\') !== false
            || !preg_match('/^[a-zA-Z0-9_-]+\.sql$/', $archivoNorm)
        ) {
            throw new InvalidArgumentException('Nombre de archivo de respaldo inválido.');
        }

        $rutaSql = $this->baseBackupsDir . DIRECTORY_SEPARATOR . $tierNorm . DIRECTORY_SEPARATOR . $archivoNorm;
        return [$tierNorm, $archivoNorm, $rutaSql];
    }

    private static function leerSha256DesdeArchivo(string $rutaSha): string {
        if (!is_file($rutaSha)) {
            return '';
        }
        $contenido = @file_get_contents($rutaSha);
        if ($contenido === false) {
            return '';
        }
        if (preg_match('/^([a-fA-F0-9]{64})\b/', trim($contenido), $m)) {
            return strtolower($m[1]);
        }
        return '';
    }

    private static function leerMetadatos(string $rutaMeta): ?array {
        if (!is_file($rutaMeta)) {
            return null;
        }
        $contenido = @file_get_contents($rutaMeta);
        if ($contenido === false || trim($contenido) === '') {
            return null;
        }
        $dec = json_decode($contenido, true);
        return is_array($dec) ? $dec : null;
    }

    /**
     * Rota archivos físicos antiguos dentro de un nivel, eliminando .sql, .sha256 y .meta.json excedentes.
     */
    public static function rotarArchivosEnDirectorio(string $tierDir, int $limiteRetencion): array {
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
                foreach ([$viejoSql . '.sha256', $viejoSql . '.meta.json'] as $extra) {
                    if (is_file($extra)) {
                        @unlink($extra);
                    }
                }
            }
        }

        return [
            'conservados' => min(count($archivosSql), $limiteRetencion),
            'eliminados'  => $eliminados,
        ];
    }

    /**
     * Persiste físicamente un respaldo (.sql, .sha256 y .meta.json) en el catálogo del servidor.
     */
    public function guardarArchivosFisicos(
        string $tier,
        string $nombreArchivo,
        string $contenidoSql,
        string $sha256,
        array $metadatos,
        ?int $limiteRotacion = null
    ): array {
        [$tierNorm, $archivoNorm, $rutaSql] = $this->validarTierYArchivo($tier, $nombreArchivo);
        $tierDir = dirname($rutaSql);

        if (!is_dir($tierDir) && !@mkdir($tierDir, 0750, true) && !is_dir($tierDir)) {
            throw new RuntimeException("No se pudo crear el directorio de respaldos: {$tierDir}");
        }

        if (@file_put_contents($rutaSql, $contenidoSql, LOCK_EX) === false) {
            throw new RuntimeException("No se pudo escribir el archivo SQL: {$rutaSql}");
        }

        $rutaSha = $rutaSql . '.sha256';
        $lineaSha = strtolower(trim($sha256)) . "  {$archivoNorm}\n";
        if (@file_put_contents($rutaSha, $lineaSha, LOCK_EX) === false) {
            @unlink($rutaSql);
            throw new RuntimeException("No se pudo escribir el archivo SHA-256: {$rutaSha}");
        }

        $rutaMeta = $rutaSql . '.meta.json';
        $metaJson = json_encode($metadatos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($metaJson !== false) {
            @file_put_contents($rutaMeta, $metaJson . "\n", LOCK_EX);
        }

        $rotacion = null;
        if ($limiteRotacion !== null && $limiteRotacion > 0) {
            $rotacion = self::rotarArchivosEnDirectorio($tierDir, $limiteRotacion);
        }

        return [
            'tier'         => $tierNorm,
            'nombreArchivo'=> $archivoNorm,
            'rutaSql'      => $rutaSql,
            'rutaSha'      => $rutaSha,
            'rutaMeta'     => $rutaMeta,
            'rutaServidor' => "storage/backups/{$tierNorm}/{$archivoNorm}",
            'rotacion'     => $rotacion,
        ];
    }

    /**
     * Genera un volcado SQL completo dentro de una transacción consistente (REPEATABLE READ)
     * acompañado de firma criptográfica SHA-256 y persistencia opcional en el catálogo del servidor.
     */
    public function generarBackupSql(?int $idActor = null, string $tier = 'manual', bool $guardarEnServidor = true): array {
        $tierNorm = self::validarTier($tier);
        $db       = $this->getDb();
        $fecha    = date('Y-m-d H:i:s');
        $sqlDump  = "-- ============================================================================\n";
        $sqlDump .= "-- U-TELL — RESGUARDO TRANSACCIONAL DE BASE DE DATOS\n";
        $sqlDump .= "-- Fecha de generación: {$fecha}\n";
        $sqlDump .= "-- Nivel GFS: {$tierNorm}\n";
        $sqlDump .= "-- Generado por Usuario ID: " . ($idActor ?? 0) . "\n";
        $sqlDump .= "-- ============================================================================\n\n";
        $sqlDump .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

        $tablas         = [];
        $resumenTablas  = [];
        $totalRegistros = 0;

        $inTransaction = false;
        try {
            $db->exec("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ");
            $inTransaction = $db->beginTransaction();
        } catch (Exception $e) {
            $inTransaction = false;
        }

        try {
            $stmtTables = $db->query("SHOW TABLES");
            while ($row = $stmtTables->fetch(PDO::FETCH_NUM)) {
                $tablas[] = $row[0];
            }

            foreach ($tablas as $tabla) {
                $stmtCreate = $db->query("SHOW CREATE TABLE `{$tabla}`");
                $createRow  = $stmtCreate->fetch(PDO::FETCH_NUM);
                $createSql  = $createRow[1] ?? '';

                $sqlDump .= "-- Estructura de tabla `{$tabla}`\n";
                $sqlDump .= "DROP TABLE IF EXISTS `{$tabla}`;\n";
                $sqlDump .= $createSql . ";\n\n";

                $stmtRows = $db->query("SELECT * FROM `{$tabla}`");
                $rows     = $stmtRows->fetchAll(PDO::FETCH_ASSOC);
                $count    = count($rows);
                $totalRegistros += $count;
                $resumenTablas[] = ['tabla' => $tabla, 'registros' => $count];

                if ($count > 0) {
                    $sqlDump .= "-- Datos de tabla `{$tabla}` ({$count} registros)\n";
                    foreach ($rows as $r) {
                        $cols = array_map(fn($c) => "`{$c}`", array_keys($r));
                        $vals = array_map(function($v) use ($db) {
                            if ($v === null) {
                                return 'NULL';
                            }
                            return $db->quote((string)$v);
                        }, array_values($r));
                        $sqlDump .= "INSERT INTO `{$tabla}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
                    }
                    $sqlDump .= "\n";
                }
            }

            if ($inTransaction && $db->inTransaction()) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($inTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $sqlDump .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        $sqlDump .= "-- Dump completed on {$fecha}\n";

        $sha256        = hash('sha256', $sqlDump);
        $nombreArchivo = "utell_backup_{$tierNorm}_" . date('Ymd_His') . '.sql';
        $tamanioBytes  = strlen($sqlDump);

        $guardadoEnServidor = false;
        $rutaServidor       = "storage/backups/{$tierNorm}/{$nombreArchivo}";
        if ($guardarEnServidor) {
            try {
                $meta = [
                    'tier'           => $tierNorm,
                    'nombreArchivo'  => $nombreArchivo,
                    'fechaHora'      => $fecha,
                    'tamanioBytes'   => $tamanioBytes,
                    'totalTablas'    => count($tablas),
                    'totalRegistros' => $totalRegistros,
                    'sha256'         => $sha256,
                    'idActor'        => $idActor,
                ];
                $limite = $tierNorm === 'manual' ? self::LIMITE_MANUAL : null;
                $this->guardarArchivosFisicos($tierNorm, $nombreArchivo, $sqlDump, $sha256, $meta, $limite);
                $guardadoEnServidor = true;
            } catch (Throwable $e) {
                error_log('BackupRepository::generarBackupSql persistencia física: ' . $e->getMessage());
            }
        }

        try {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'BACKUP_SISTEMA',
                "Resguardo SQL completo generado ({$nombreArchivo}, nivel {$tierNorm}). Tablas: " . count($tablas) . ", Registros: {$totalRegistros}. SHA-256: " . substr($sha256, 0, 16) . "...",
                'sistema',
                null,
                null,
                json_encode([
                    'tier'               => $tierNorm,
                    'archivo'            => $nombreArchivo,
                    'tablas'             => count($tablas),
                    'registros'          => $totalRegistros,
                    'sha256'             => $sha256,
                    'guardadoEnServidor' => $guardadoEnServidor,
                    'rutaServidor'       => $guardadoEnServidor ? $rutaServidor : null,
                ], JSON_UNESCAPED_UNICODE)
            );
        } catch (Throwable $e) {
            error_log('BackupRepository::generarBackupSql auditoría: ' . $e->getMessage());
        }

        return [
            'tier'               => $tierNorm,
            'nombreArchivo'      => $nombreArchivo,
            'fechaHora'          => $fecha,
            'totalTablas'        => count($tablas),
            'totalRegistros'     => $totalRegistros,
            'resumenTablas'      => $resumenTablas,
            'sha256'             => $sha256,
            'tamanioBytes'       => $tamanioBytes,
            'guardadoEnServidor' => $guardadoEnServidor,
            'rutaServidor'       => $guardadoEnServidor ? $rutaServidor : null,
            'contenidoSql'       => $sqlDump,
        ];
    }

    /**
     * Lista todos los respaldos físicos alojados en el catálogo del servidor (manual, diario, semanal, mensual)
     * verificando en tiempo real su integridad contra la firma SHA-256 asociada.
     */
    public function listarCatalogoBackups(): array {
        $items = [];
        $espacioTotalBytes = 0;

        foreach (self::TIERS_VALIDOS as $tier) {
            $tierDir = $this->baseBackupsDir . DIRECTORY_SEPARATOR . $tier;
            if (!is_dir($tierDir)) {
                continue;
            }
            $archivosSql = glob($tierDir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
            foreach ($archivosSql as $rutaSql) {
                if (!is_file($rutaSql)) {
                    continue;
                }
                $nombre = basename($rutaSql);
                if (!preg_match('/^[a-zA-Z0-9_-]+\.sql$/', $nombre)) {
                    continue;
                }

                $size = (int)(@filesize($rutaSql) ?: 0);
                $mtime = (int)(@filemtime($rutaSql) ?: time());
                $espacioTotalBytes += $size;

                $meta = self::leerMetadatos($rutaSql . '.meta.json');
                $shaArchivo = self::leerSha256DesdeArchivo($rutaSql . '.sha256');
                $shaMeta = is_array($meta) && !empty($meta['sha256']) ? strtolower(trim((string)$meta['sha256'])) : '';
                $shaEsperado = $shaArchivo !== '' ? $shaArchivo : $shaMeta;
                $shaActual = (string)(@hash_file('sha256', $rutaSql) ?: '');
                $tieneFirma = ($shaEsperado !== '');
                $integro = $tieneFirma ? ($shaActual !== '' && hash_equals($shaEsperado, strtolower($shaActual))) : true;

                $items[] = [
                    'id'                  => "{$tier}/{$nombre}",
                    'tier'                => $tier,
                    'nombreArchivo'       => $nombre,
                    'rutaServidor'        => "storage/backups/{$tier}/{$nombre}",
                    'fechaHora'           => is_array($meta) && !empty($meta['fechaHora']) ? (string)$meta['fechaHora'] : date('Y-m-d H:i:s', $mtime),
                    'mtime'               => $mtime,
                    'tamanioBytes'        => $size,
                    'totalTablas'         => is_array($meta) && isset($meta['totalTablas']) ? (int)$meta['totalTablas'] : null,
                    'totalRegistros'      => is_array($meta) && isset($meta['totalRegistros']) ? (int)$meta['totalRegistros'] : null,
                    'sha256'              => $shaActual,
                    'sha256Esperado'      => $tieneFirma ? $shaEsperado : $shaActual,
                    'tieneFirmaSha256'    => $tieneFirma,
                    'archivoFisicoExiste' => true,
                    'integro'             => $integro,
                ];
            }
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = $b['mtime'] <=> $a['mtime'];
            return $cmp !== 0 ? $cmp : strcmp($b['nombreArchivo'], $a['nombreArchivo']);
        });

        return [
            'totalArchivos'     => count($items),
            'espacioTotalBytes' => $espacioTotalBytes,
            'items'             => $items,
        ];
    }

    /**
     * Obtiene el contenido de un archivo físico del catálogo validando su firma SHA-256.
     */
    public function obtenerBackupCatalogo(string $tier, string $nombreArchivo): array {
        [$tierNorm, $archivoNorm, $rutaSql] = $this->validarTierYArchivo($tier, $nombreArchivo);
        if (!is_file($rutaSql)) {
            throw new DomainException('El archivo físico solicitado no existe en el catálogo.');
        }

        $sql = @file_get_contents($rutaSql);
        if ($sql === false) {
            throw new RuntimeException('No se pudo leer el archivo físico de respaldo.');
        }

        $shaActual = hash('sha256', $sql);
        $shaEsperado = self::leerSha256DesdeArchivo($rutaSql . '.sha256');
        if ($shaEsperado === '') {
            $meta = self::leerMetadatos($rutaSql . '.meta.json');
            if (is_array($meta) && !empty($meta['sha256'])) {
                $shaEsperado = strtolower(trim((string)$meta['sha256']));
            }
        }

        if ($shaEsperado !== '' && !hash_equals($shaEsperado, strtolower($shaActual))) {
            throw new DomainException('El archivo físico presenta alteración en su firma SHA-256. Descarga bloqueada por seguridad.');
        }

        return [
            'tier'          => $tierNorm,
            'nombreArchivo' => $archivoNorm,
            'tamanioBytes'  => strlen($sql),
            'sha256'        => $shaActual,
            'contenidoSql'  => $sql,
        ];
    }

    /**
     * Restaura la base de datos directamente desde un respaldo físico del catálogo del servidor.
     */
    public function restaurarDesdeCatalogo(string $tier, string $nombreArchivo, ?int $idActor = null): array {
        [$tierNorm, $archivoNorm, $rutaSql] = $this->validarTierYArchivo($tier, $nombreArchivo);
        if (!is_file($rutaSql)) {
            throw new DomainException('El archivo físico solicitado no existe en el catálogo.');
        }

        $sql = @file_get_contents($rutaSql);
        if ($sql === false) {
            throw new RuntimeException('No se pudo leer el archivo físico de respaldo.');
        }

        $shaEsperado = self::leerSha256DesdeArchivo($rutaSql . '.sha256');
        if ($shaEsperado === '') {
            $meta = self::leerMetadatos($rutaSql . '.meta.json');
            if (is_array($meta) && !empty($meta['sha256'])) {
                $shaEsperado = strtolower(trim((string)$meta['sha256']));
            }
        }

        $resultado = $this->restaurarBackupSql(
            $sql,
            $shaEsperado !== '' ? $shaEsperado : null,
            $archivoNorm,
            $idActor
        );
        $resultado['origen'] = "catalogo:{$tierNorm}";
        $resultado['tier'] = $tierNorm;
        return $resultado;
    }

    /**
     * Elimina un respaldo del catálogo y borra sus archivos físicos asociados (.sql, .sha256, .meta.json).
     */
    public function eliminarBackupCatalogo(string $tier, string $nombreArchivo, ?int $idActor = null, bool $auditar = true): array {
        [$tierNorm, $archivoNorm, $rutaSql] = $this->validarTierYArchivo($tier, $nombreArchivo);
        if (!is_file($rutaSql)) {
            throw new DomainException('El archivo físico solicitado no existe en el catálogo.');
        }

        $tamanio = (int)(@filesize($rutaSql) ?: 0);
        $sha = self::leerSha256DesdeArchivo($rutaSql . '.sha256');

        if (!@unlink($rutaSql)) {
            throw new RuntimeException('No se pudo eliminar el archivo físico SQL del servidor.');
        }
        foreach ([$rutaSql . '.sha256', $rutaSql . '.meta.json'] as $extra) {
            if (is_file($extra)) {
                @unlink($extra);
            }
        }

        if ($auditar) {
            try {
                (new AuditoriaRepository())->registrar(
                    $idActor,
                    'ELIMINAR_BACKUP_CATALOGO',
                    "Resguardo físico eliminado del catálogo ({$tierNorm}/{$archivoNorm}).",
                    'sistema',
                    null,
                    json_encode([
                        'tier'         => $tierNorm,
                        'archivo'      => $archivoNorm,
                        'tamanioBytes' => $tamanio,
                        'sha256'       => $sha !== '' ? $sha : null,
                    ], JSON_UNESCAPED_UNICODE),
                    null
                );
            } catch (Throwable $e) {
                error_log('BackupRepository::eliminarBackupCatalogo auditoría: ' . $e->getMessage());
            }
        }

        return [
            'success'       => true,
            'tier'          => $tierNorm,
            'nombreArchivo' => $archivoNorm,
        ];
    }

    /**
     * Divide un volcado SQL en sentencias individuales respetando comillas,
     * backticks, escapes y comentarios de línea/bloque.
     * Los comentarios condicionales de MySQL (/*!...*\/) se preservan.
     *
     * @return string[]
     */
    public static function dividirSentenciasSql(string $sql): array {
        $len         = strlen($sql);
        $sentencias  = [];
        $actual      = '';
        $inSingle    = false;
        $inDouble    = false;
        $inBacktick  = false;
        $inLineComm  = false;
        $inBlockComm = false;
        $keepBlock   = false;

        for ($i = 0; $i < $len; $i++) {
            $ch   = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComm) {
                if ($ch === "\n") {
                    $inLineComm = false;
                    $actual .= "\n";
                }
                continue;
            }

            if ($inBlockComm) {
                if ($keepBlock) {
                    $actual .= $ch;
                }
                if ($ch === '*' && $next === '/') {
                    if ($keepBlock) {
                        $actual .= '/';
                    }
                    $i++;
                    $inBlockComm = false;
                    $keepBlock   = false;
                }
                continue;
            }

            if ($inSingle) {
                $actual .= $ch;
                if ($ch === '\\') {
                    if ($i + 1 < $len) {
                        $actual .= $sql[++$i];
                    }
                } elseif ($ch === "'") {
                    if ($next === "'") {
                        $actual .= $sql[++$i];
                    } else {
                        $inSingle = false;
                    }
                }
                continue;
            }

            if ($inDouble) {
                $actual .= $ch;
                if ($ch === '\\') {
                    if ($i + 1 < $len) {
                        $actual .= $sql[++$i];
                    }
                } elseif ($ch === '"') {
                    if ($next === '"') {
                        $actual .= $sql[++$i];
                    } else {
                        $inDouble = false;
                    }
                }
                continue;
            }

            if ($inBacktick) {
                $actual .= $ch;
                if ($ch === '`') {
                    if ($next === '`') {
                        $actual .= $sql[++$i];
                    } else {
                        $inBacktick = false;
                    }
                }
                continue;
            }

            // Comentarios de línea: '-- ' / '--\t' / '--\r' / '--\n' / '--' al final o '#'
            if ($ch === '#') {
                $inLineComm = true;
                continue;
            }
            if ($ch === '-' && $next === '-') {
                $after = ($i + 2 < $len) ? $sql[$i + 2] : "\n";
                if ($after === ' ' || $after === "\t" || $after === "\r" || $after === "\n") {
                    $inLineComm = true;
                    $i++;
                    continue;
                }
            }

            // Comentarios de bloque /* ... */ (preservando /*! ... */ de MySQL)
            if ($ch === '/' && $next === '*') {
                $keepBlock   = ($i + 2 < $len && $sql[$i + 2] === '!');
                $inBlockComm = true;
                if ($keepBlock) {
                    $actual .= '/*';
                }
                $i++;
                continue;
            }

            if ($ch === "'") {
                $inSingle = true;
                $actual .= $ch;
                continue;
            }
            if ($ch === '"') {
                $inDouble = true;
                $actual .= $ch;
                continue;
            }
            if ($ch === '`') {
                $inBacktick = true;
                $actual .= $ch;
                continue;
            }

            if ($ch === ';') {
                $trimmed = trim($actual);
                if ($trimmed !== '') {
                    $sentencias[] = $trimmed;
                }
                $actual = '';
                continue;
            }

            $actual .= $ch;
        }

        $trimmed = trim($actual);
        if ($trimmed !== '') {
            $sentencias[] = $trimmed;
        }

        return $sentencias;
    }

    /**
     * Restaura la base de datos desde un volcado SQL generado por U-Tell (T07),
     * validando opcionalmente su huella criptográfica SHA-256 y bloqueando comandos peligrosos.
     */
    public function restaurarBackupSql(
        string $sqlContenido,
        ?string $sha256Esperado = null,
        ?string $nombreArchivo = null,
        ?int $idActor = null
    ): array {
        // Eliminar BOM UTF-8 inicial si estuviera presente
        if (strncmp($sqlContenido, "\xEF\xBB\xBF", 3) === 0) {
            $sqlContenido = substr($sqlContenido, 3);
        }

        $maxBytes = 15 * 1024 * 1024;
        if (trim($sqlContenido) === '') {
            throw new InvalidArgumentException('El archivo SQL está vacío.');
        }
        if (strlen($sqlContenido) > $maxBytes) {
            throw new InvalidArgumentException('El archivo SQL supera el tamaño máximo permitido (15 MB).');
        }

        $sha256Calculado = hash('sha256', $sqlContenido);
        $esperadoNorm    = strtolower(trim((string)($sha256Esperado ?? '')));

        if ($esperadoNorm !== '' && !hash_equals($esperadoNorm, $sha256Calculado)) {
            throw new DomainException('La firma SHA-256 no coincide con el archivo SQL seleccionado. Restauración cancelada por posible adulteración.');
        }

        $sentencias = self::dividirSentenciasSql($sqlContenido);
        if (count($sentencias) < 2) {
            throw new DomainException('El archivo SQL no contiene sentencias válidas para restaurar.');
        }

        $patronPeligroso = '/\b(DROP\s+DATABASE|CREATE\s+DATABASE|ALTER\s+DATABASE|GRANT\s+|REVOKE\s+|INTO\s+OUTFILE|INTO\s+DUMPFILE|LOAD_FILE\s*\(|SHUTDOWN|FLUSH\s+PRIVILEGES)\b/i';
        $tieneUsuarios      = false;
        $tienePublicaciones = false;

        foreach ($sentencias as $stmt) {
            if (preg_match($patronPeligroso, $stmt) || preg_match('/^\s*USE\s+/i', $stmt)) {
                throw new DomainException('El archivo SQL contiene comandos no permitidos para restauración desde la interfaz web.');
            }
            if (preg_match('/^\s*(?:CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+(?:IGNORE\s+)?INTO)\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                $tLow = strtolower($m[1]);
                if ($tLow === 'usuarios') {
                    $tieneUsuarios = true;
                } elseif ($tLow === 'publicaciones') {
                    $tienePublicaciones = true;
                }
            }
        }

        if (!$tieneUsuarios || !$tienePublicaciones) {
            throw new DomainException('El archivo SQL no corresponde a un resguardo válido de U-Tell (faltan tablas principales usuarios/publicaciones).');
        }

        $nombreLimpio = basename(trim((string)($nombreArchivo ?? '')));
        if ($nombreLimpio === '') {
            $nombreLimpio = 'backup_restaurado.sql';
        }

        $sentenciasEjecutadas = 0;
        $tablasSet            = [];
        $db                   = $this->getDb();

        // No se usa beginTransaction porque DDL (DROP/CREATE TABLE) en MySQL produce commit implícito
        $db->exec("SET NAMES utf8mb4");
        $db->exec("SET FOREIGN_KEY_CHECKS = 0");

        try {
            foreach ($sentencias as $stmt) {
                $db->exec($stmt);
                $sentenciasEjecutadas++;
                if (preg_match('/^\s*(?:CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+(?:IGNORE\s+)?INTO)\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                    $tablasSet[$m[1]] = true;
                }
            }
        } finally {
            try {
                $db->exec("SET FOREIGN_KEY_CHECKS = 1");
            } catch (Throwable $ignored) {}
        }

        $tablasRestauradas = array_keys($tablasSet);
        sort($tablasRestauradas);
        $fecha = date('Y-m-d H:i:s');

        try {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'RESTAURAR_BACKUP',
                "Restauración SQL completada ({$nombreLimpio}). Tablas: " . count($tablasRestauradas) . ", Sentencias: {$sentenciasEjecutadas}. SHA-256: " . substr($sha256Calculado, 0, 16) . "...",
                'sistema',
                null,
                null,
                json_encode([
                    'archivo'          => $nombreLimpio,
                    'tablas'           => count($tablasRestauradas),
                    'sentencias'       => $sentenciasEjecutadas,
                    'sha256'           => $sha256Calculado,
                    'sha256Verificado' => ($esperadoNorm !== ''),
                ], JSON_UNESCAPED_UNICODE)
            );
        } catch (Throwable $e) {
            error_log("BackupRepository::restaurarBackupSql auditoría: " . $e->getMessage());
        }

        $integridad = null;
        try {
            $integridad = IntegridadService::getInstance()->verificarIntegridadGlobal();
        } catch (Throwable $e) {
            error_log("BackupRepository::restaurarBackupSql integridad: " . $e->getMessage());
        }

        return [
            'success'              => true,
            'nombreArchivo'        => $nombreLimpio,
            'fechaHora'            => $fecha,
            'sha256'               => $sha256Calculado,
            'sha256Verificado'     => ($esperadoNorm !== ''),
            'sentenciasEjecutadas' => $sentenciasEjecutadas,
            'tablasRestauradas'    => $tablasRestauradas,
            'totalTablas'          => count($tablasRestauradas),
            'integridad'           => $integridad,
        ];
    }
}
