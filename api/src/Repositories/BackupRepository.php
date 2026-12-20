<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/AuditoriaRepository.php';
require_once __DIR__ . '/../Services/IntegridadService.php';

/**
 * Repositorio dedicado al Resguardo y Verificación de Integridad (Punto T07).
 */
class BackupRepository {
    private $db;

    public function __construct() {
        $this->db = db::getInstance()->getConnection();
    }

    /**
     * Genera un volcado SQL completo dentro de una transacción consistente (REPEATABLE READ)
     * acompañado de firma criptográfica SHA-256.
     */
    public function generarBackupSql(?int $idActor = null): array {
        $fecha = date('Y-m-d H:i:s');
        $sqlDump  = "-- ============================================================================\n";
        $sqlDump .= "-- U-TELL — RESGUARDO TRANSACCIONAL DE BASE DE DATOS\n";
        $sqlDump .= "-- Fecha de generación: {$fecha}\n";
        $sqlDump .= "-- Generado por Usuario ID: " . ($idActor ?? 0) . "\n";
        $sqlDump .= "-- ============================================================================\n\n";
        $sqlDump .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

        $tablas         = [];
        $resumenTablas  = [];
        $totalRegistros = 0;

        $inTransaction = false;
        try {
            $this->db->exec("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ");
            $inTransaction = $this->db->beginTransaction();
        } catch (Exception $e) {
            $inTransaction = false;
        }

        try {
            $stmtTables = $this->db->query("SHOW TABLES");
            while ($row = $stmtTables->fetch(PDO::FETCH_NUM)) {
                $tablas[] = $row[0];
            }

            foreach ($tablas as $tabla) {
                $stmtCreate = $this->db->query("SHOW CREATE TABLE `{$tabla}`");
                $createRow  = $stmtCreate->fetch(PDO::FETCH_NUM);
                $createSql  = $createRow[1] ?? '';

                $sqlDump .= "-- Estructura de tabla `{$tabla}`\n";
                $sqlDump .= "DROP TABLE IF EXISTS `{$tabla}`;\n";
                $sqlDump .= $createSql . ";\n\n";

                $stmtRows = $this->db->query("SELECT * FROM `{$tabla}`");
                $rows     = $stmtRows->fetchAll(PDO::FETCH_ASSOC);
                $count    = count($rows);
                $totalRegistros += $count;
                $resumenTablas[] = ['tabla' => $tabla, 'registros' => $count];

                if ($count > 0) {
                    $sqlDump .= "-- Datos de tabla `{$tabla}` ({$count} registros)\n";
                    foreach ($rows as $r) {
                        $cols = array_map(fn($c) => "`{$c}`", array_keys($r));
                        $vals = array_map(function($v) {
                            if ($v === null) {
                                return 'NULL';
                            }
                            return $this->db->quote((string)$v);
                        }, array_values($r));
                        $sqlDump .= "INSERT INTO `{$tabla}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
                    }
                    $sqlDump .= "\n";
                }
            }

            if ($inTransaction && $this->db->inTransaction()) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($inTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $sqlDump .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        $sqlDump .= "-- Dump completed on {$fecha}\n";

        $sha256        = hash('sha256', $sqlDump);
        $nombreArchivo = 'utell_backup_' . date('Ymd_His') . '.sql';

        (new AuditoriaRepository())->registrar(
            $idActor,
            'BACKUP_SISTEMA',
            "Resguardo SQL completo generado ({$nombreArchivo}). Tablas: " . count($tablas) . ", Registros: {$totalRegistros}. SHA-256: " . substr($sha256, 0, 16) . "...",
            'sistema',
            null,
            null,
            json_encode(['archivo' => $nombreArchivo, 'tablas' => count($tablas), 'registros' => $totalRegistros, 'sha256' => $sha256])
        );

        return [
            'nombreArchivo'  => $nombreArchivo,
            'fechaHora'      => $fecha,
            'totalTablas'    => count($tablas),
            'totalRegistros' => $totalRegistros,
            'resumenTablas'  => $resumenTablas,
            'sha256'         => $sha256,
            'tamanioBytes'   => strlen($sqlDump),
            'contenidoSql'   => $sqlDump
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

        // No se usa beginTransaction porque DDL (DROP/CREATE TABLE) en MySQL produce commit implícito
        $this->db->exec("SET NAMES utf8mb4");
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");

        try {
            foreach ($sentencias as $stmt) {
                $this->db->exec($stmt);
                $sentenciasEjecutadas++;
                if (preg_match('/^\s*(?:CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+(?:IGNORE\s+)?INTO)\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                    $tablasSet[$m[1]] = true;
                }
            }
        } finally {
            try {
                $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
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
