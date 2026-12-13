<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/AuditoriaRepository.php';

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
}
