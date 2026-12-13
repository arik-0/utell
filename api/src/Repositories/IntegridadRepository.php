<?php
require_once __DIR__ . '/../config/db.php';

/**
 * Repositorio de integridad para Dígitos Verificadores Horizontales y Verticales (T08).
 */
class IntegridadRepository {
    private $db;
    private bool $esquemaListo = false;

    public const TABLAS_CRITICAS = [
        'usuarios' => [
            'pk'     => 'idUsuario',
            'campos' => ['idUsuario', 'nombre', 'apellido', 'email', 'tipoPerfil', 'idRol', 'estadoCuenta'],
        ],
        'publicaciones' => [
            'pk'     => 'idPublicacion',
            'campos' => ['idPublicacion', 'idUsuario', 'tipoPublicacion', 'titulo', 'texto', 'estado'],
        ],
    ];

    public function __construct() {
        $this->db = db::getInstance()->getConnection();
    }

    public function asegurarEsquemaIntegridad(): void {
        if ($this->esquemaListo) {
            return;
        }
        $this->esquemaListo = true;
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `digitos_verificadores_verticales` (
                  `nombreTabla`        VARCHAR(60) NOT NULL,
                  `dvv`                VARCHAR(64) NOT NULL,
                  `totalRegistros`     INT(11) NOT NULL DEFAULT 0,
                  `fechaActualizacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`nombreTabla`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            foreach (array_keys(self::TABLAS_CRITICAS) as $tabla) {
                $cols = $this->db->query("SHOW COLUMNS FROM `{$tabla}` LIKE 'dvh'")->fetchAll(PDO::FETCH_ASSOC);
                if (empty($cols)) {
                    $this->db->exec("ALTER TABLE `{$tabla}` ADD COLUMN `dvh` VARCHAR(64) DEFAULT NULL");
                }
            }
        } catch (Exception $e) {
            error_log("asegurarEsquemaIntegridad: " . $e->getMessage());
        }
    }

    public function obtenerFilasCriticas(string $tabla): array {
        $this->asegurarEsquemaIntegridad();
        $cfg = self::TABLAS_CRITICAS[$tabla] ?? null;
        if (!$cfg) {
            throw new InvalidArgumentException("Tabla no habilitada para DVH/DVV: {$tabla}");
        }
        $pk   = $cfg['pk'];
        $cols = implode(', ', array_map(static fn($c) => "`{$c}`", $cfg['campos']));
        $sql  = "SELECT {$cols}, `dvh` FROM `{$tabla}` ORDER BY `{$pk}` ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function actualizarDvhFila(string $tabla, int $pkValor, string $dvh): void {
        $cfg = self::TABLAS_CRITICAS[$tabla] ?? null;
        if (!$cfg) {
            return;
        }
        $pk = $cfg['pk'];
        $stmt = $this->db->prepare("UPDATE `{$tabla}` SET `dvh` = :dvh WHERE `{$pk}` = :id");
        $stmt->execute([':dvh' => $dvh, ':id' => $pkValor]);
    }

    public function obtenerDvvAlmacenado(string $tabla): ?array {
        $this->asegurarEsquemaIntegridad();
        $stmt = $this->db->prepare("SELECT nombreTabla, dvv, totalRegistros, fechaActualizacion FROM digitos_verificadores_verticales WHERE nombreTabla = :t LIMIT 1");
        $stmt->execute([':t' => $tabla]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function guardarDvv(string $tabla, string $dvv, int $totalRegistros): void {
        $this->asegurarEsquemaIntegridad();
        $stmt = $this->db->prepare("
            INSERT INTO digitos_verificadores_verticales (nombreTabla, dvv, totalRegistros, fechaActualizacion)
            VALUES (:t, :dvv, :cnt, NOW())
            ON DUPLICATE KEY UPDATE dvv = VALUES(dvv), totalRegistros = VALUES(totalRegistros), fechaActualizacion = NOW()
        ");
        $stmt->execute([':t' => $tabla, ':dvv' => $dvv, ':cnt' => $totalRegistros]);
    }
}
