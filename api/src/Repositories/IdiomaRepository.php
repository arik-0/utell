<?php
require_once __DIR__ . '/../config/db.php';

/**
 * Repositorio de gestión dinámica de idiomas y leyendas en base de datos (T05).
 * Sin hojas de recursos estáticos.
 */
class IdiomaRepository {
    private $db;
    private bool $esquemaListo = false;

    public function __construct() {
        $this->db = db::getInstance()->getConnection();
    }

    public function asegurarEsquemaIdiomas(): void {
        if ($this->esquemaListo) {
            return;
        }
        $this->esquemaListo = true;
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `idiomas` (
                  `idIdioma`  INT(11) NOT NULL AUTO_INCREMENT,
                  `codigo`    VARCHAR(10) NOT NULL,
                  `nombre`    VARCHAR(80) NOT NULL,
                  `activo`    TINYINT(1) NOT NULL DEFAULT 1,
                  `esDefault` TINYINT(1) NOT NULL DEFAULT 0,
                  PRIMARY KEY (`idIdioma`),
                  UNIQUE KEY `uq_idioma_codigo` (`codigo`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `idioma_leyendas` (
                  `idLeyenda` INT(11) NOT NULL AUTO_INCREMENT,
                  `idIdioma`  INT(11) NOT NULL,
                  `clave`     VARCHAR(100) NOT NULL,
                  `texto`     VARCHAR(500) NOT NULL,
                  PRIMARY KEY (`idLeyenda`),
                  UNIQUE KEY `uq_idioma_clave` (`idIdioma`, `clave`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $cnt = (int)$this->db->query("SELECT COUNT(*) FROM idiomas")->fetchColumn();
            if ($cnt === 0) {
                $this->db->exec("INSERT IGNORE INTO idiomas (idIdioma, codigo, nombre, activo, esDefault) VALUES (1, 'es', 'Español', 1, 1), (2, 'en', 'English', 1, 0)");
                $semilla = [
                    [1, 'nav.feed', 'Feed'],
                    [1, 'nav.descubrir', 'Descubrir'],
                    [1, 'nav.mensajes', 'Mensajes'],
                    [1, 'nav.amigos', 'Amigos'],
                    [1, 'nav.tablero', 'Tablero'],
                    [1, 'nav.moderacion', 'Moderación'],
                    [1, 'action.nueva_consulta', 'Nueva Consulta'],
                    [1, 'action.nueva_experiencia', 'Nueva Experiencia'],
                    [1, 'action.ayuda', 'Ayuda en Línea'],
                    [1, 'action.cerrar_sesion', 'Cerrar sesión'],
                    [2, 'nav.feed', 'Feed'],
                    [2, 'nav.descubrir', 'Discover'],
                    [2, 'nav.mensajes', 'Messages'],
                    [2, 'nav.amigos', 'Friends'],
                    [2, 'nav.tablero', 'Dashboard'],
                    [2, 'nav.moderacion', 'Moderation'],
                    [2, 'action.nueva_consulta', 'New Question'],
                    [2, 'action.nueva_experiencia', 'New Review'],
                    [2, 'action.ayuda', 'Online Help'],
                    [2, 'action.cerrar_sesion', 'Sign out'],
                ];
                $stmt = $this->db->prepare("INSERT IGNORE INTO idioma_leyendas (idIdioma, clave, texto) VALUES (:i, :c, :t)");
                foreach ($semilla as $row) {
                    $stmt->execute([':i' => $row[0], ':c' => $row[1], ':t' => $row[2]]);
                }
            }
        } catch (Exception $e) {
            error_log("asegurarEsquemaIdiomas: " . $e->getMessage());
        }
    }

    public function obtenerIdiomas(): array {
        $this->asegurarEsquemaIdiomas();
        return $this->db->query("SELECT idIdioma, codigo, nombre, activo, esDefault FROM idiomas WHERE activo = 1 ORDER BY esDefault DESC, idIdioma ASC")
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,string> */
    public function obtenerLeyendas(string $codigo): array {
        $this->asegurarEsquemaIdiomas();
        $stmt = $this->db->prepare("
            SELECT l.clave, l.texto
            FROM idioma_leyendas l
            INNER JOIN idiomas i ON l.idIdioma = i.idIdioma
            WHERE LOWER(i.codigo) = LOWER(:codigo) AND i.activo = 1
        ");
        $stmt->execute([':codigo' => trim($codigo)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $map[$r['clave']] = $r['texto'];
        }
        return $map;
    }

    public function crearIdioma(string $codigo, string $nombre): int {
        $this->asegurarEsquemaIdiomas();
        $cod = strtolower(trim($codigo));
        $nom = trim($nombre);
        $stmt = $this->db->prepare("INSERT INTO idiomas (codigo, nombre, activo, esDefault) VALUES (:c, :n, 1, 0)");
        $stmt->execute([':c' => $cod, ':n' => $nom]);
        return (int)$this->db->lastInsertId();
    }

    public function guardarLeyenda(string $codigoIdioma, string $clave, string $texto): bool {
        $this->asegurarEsquemaIdiomas();
        $stmtId = $this->db->prepare("SELECT idIdioma FROM idiomas WHERE LOWER(codigo) = LOWER(:c) LIMIT 1");
        $stmtId->execute([':c' => trim($codigoIdioma)]);
        $idIdioma = (int)$stmtId->fetchColumn();
        if ($idIdioma <= 0) {
            throw new DomainException("El idioma '{$codigoIdioma}' no existe.");
        }
        $stmt = $this->db->prepare("
            INSERT INTO idioma_leyendas (idIdioma, clave, texto)
            VALUES (:id, :clave, :texto)
            ON DUPLICATE KEY UPDATE texto = VALUES(texto)
        ");
        return $stmt->execute([
            ':id'    => $idIdioma,
            ':clave' => trim($clave),
            ':texto' => trim($texto),
        ]);
    }
}
