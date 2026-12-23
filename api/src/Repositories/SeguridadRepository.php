<?php
require_once __DIR__ . '/../Models/Usuario.php';
require_once __DIR__ . '/../Models/GrupoPermiso.php';
require_once __DIR__ . '/../Models/Permiso.php';
require_once __DIR__ . '/AuditoriaRepository.php';

class SeguridadRepository {
    private $db;
    private bool $rbacVerificado = false;

    public function __construct() {
        $this->db = db::getInstance()->getConnection();
    }

    private function obtenerRolDuenoId(): int {
        try {
            $id = $this->db->query("SELECT idRol FROM roles WHERE nombreRol = 'Dueño' LIMIT 1")->fetchColumn();
            if ($id) {
                return (int)$id;
            }
        } catch (Exception $e) {}
        return 7;
    }

    private function obtenerResumenUsuarioSeguridad(int $idUsuario): ?array {
        $stmt = $this->db->prepare("
            SELECT u.idUsuario, u.email, u.idRol, u.tipoPerfil, COALESCE(u.estadoCuenta, 'activo') AS estadoCuenta,
                   r.nombreRol
            FROM usuarios u
            LEFT JOIN roles r ON u.idRol = r.idRol
            WHERE u.idUsuario = :id LIMIT 1
        ");
        $stmt->execute([':id' => $idUsuario]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $idRolDueno = $this->obtenerRolDuenoId();
        $row['esDueno'] = ($row['tipoPerfil'] === 'Dueño' || $row['nombreRol'] === 'Dueño' || (int)$row['idRol'] === $idRolDueno);
        $row['esAdmin'] = ($row['esDueno'] || (int)$row['idRol'] === 1 || $row['tipoPerfil'] === 'Administrador');
        return $row;
    }

    public function esUsuarioDueno(int $idUsuario): bool {
        $this->asegurarTablasRbac();
        $info = $this->obtenerResumenUsuarioSeguridad($idUsuario);
        if ($info && $info['esDueno']) {
            return true;
        }
        try {
            $arbol = $this->construirArbolCompositeUsuario($idUsuario);
            return $arbol->tienePermiso('OWNER_FULL');
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Patrón GoF Composite RBAC: construye el árbol en memoria con todos los GrupoPermiso
     * asignados al usuario (soporte de múltiples grupos por usuario y subgrupos anidados).
     */
    public function construirArbolCompositeUsuario(int $idUsuario): GrupoPermiso {
        $this->asegurarTablasRbac();
        $raizUsuario = new GrupoPermiso("Usuario_{$idUsuario}", "Composición RBAC de múltiples grupos");

        try {
            $rowsGrupos = $this->db->query("SELECT * FROM grupos_permiso ORDER BY idGrupoPermiso ASC")->fetchAll(PDO::FETCH_ASSOC);
            $nodosGrupo = [];
            foreach ($rowsGrupos as $g) {
                $idG = (int)$g['idGrupoPermiso'];
                $idPadre = !empty($g['idGrupoPadre']) ? (int)$g['idGrupoPadre'] : null;
                $nodosGrupo[$idG] = new GrupoPermiso((string)$g['nombre'], (string)($g['descripcion'] ?? ''), $idG, $idPadre);
            }

            $rowsRel = $this->db->query("
                SELECT gpp.idGrupoPermiso, p.idPermiso, p.nombre, p.codigoAccion
                FROM grupos_permiso_permisos gpp
                INNER JOIN permisos p ON gpp.idPermiso = p.idPermiso
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsRel as $rel) {
                $idG = (int)$rel['idGrupoPermiso'];
                if (isset($nodosGrupo[$idG])) {
                    $nodosGrupo[$idG]->agregarComponente(
                        new Permiso((string)$rel['nombre'], (string)$rel['codigoAccion'], (int)$rel['idPermiso'])
                    );
                }
            }

            // Enlazar jerarquía Composite entre grupos (herencia de subgrupos vía idGrupoPadre)
            foreach ($rowsGrupos as $g) {
                $idG = (int)$g['idGrupoPermiso'];
                $idPadre = !empty($g['idGrupoPadre']) ? (int)$g['idGrupoPadre'] : 0;
                if ($idPadre > 0 && $idPadre !== $idG && isset($nodosGrupo[$idG], $nodosGrupo[$idPadre])) {
                    $nodosGrupo[$idG]->agregarComponente($nodosGrupo[$idPadre]);
                }
            }

            $stmtUserGrupos = $this->db->prepare("SELECT idGrupoPermiso FROM detalle_grupo_permiso WHERE idUsuario = :id");
            $stmtUserGrupos->execute([':id' => $idUsuario]);
            $idsAsignados = $stmtUserGrupos->fetchAll(PDO::FETCH_COLUMN);

            foreach ($idsAsignados as $idG) {
                $idGrupo = (int)$idG;
                if (isset($nodosGrupo[$idGrupo])) {
                    $raizUsuario->agregarComponente($nodosGrupo[$idGrupo]);
                }
            }
        } catch (Exception $e) {
            error_log("construirArbolCompositeUsuario: " . $e->getMessage());
        }

        return $raizUsuario;
    }

    public function obtenerGruposUsuario(int $idUsuario): array {
        $this->asegurarTablasRbac();
        try {
            $stmt = $this->db->prepare("
                SELECT gp.idGrupoPermiso, gp.nombre, gp.descripcion, dgp.fechaAsignacion
                FROM detalle_grupo_permiso dgp
                INNER JOIN grupos_permiso gp ON dgp.idGrupoPermiso = gp.idGrupoPermiso
                WHERE dgp.idUsuario = :id
                ORDER BY gp.idGrupoPermiso ASC
            ");
            $stmt->execute([':id' => $idUsuario]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Obtiene la lista consolidada de códigos de permiso para un usuario (RBAC Composite).
     */
    public function obtenerPermisosUsuario(int $idUsuario): array {
        $this->asegurarTablasRbac();
        $user = $this->obtenerResumenUsuarioSeguridad($idUsuario);
        if (!$user) {
            return [];
        }

        $arbol    = $this->construirArbolCompositeUsuario($idUsuario);
        $permisos = array_merge([
            'POST_CREATE',
            'POST_REPLY',
            'SEND_DIRECT_MESSAGE',
        ], $arbol->obtenerCodigosPermiso());

        if (in_array($user['tipoPerfil'], ['Estudiante', 'Docente', 'Graduado', 'Dueño'], true)) {
            $permisos[] = 'RATE_UNIVERSITY';
        }

        if (in_array($user['tipoPerfil'], ['Institución', 'Universidad', 'Facultad', 'Docente', 'Dueño'], true) || (int)$user['idRol'] === 6) {
            $permisos[] = 'VIEW_INSTITUTION_METRICS';
            $permisos[] = 'OFFICIAL_BADGE';
        }

        if ($user['esDueno'] || $arbol->tienePermiso('OWNER_FULL')) {
            try {
                $todosCodigos = $this->db->query("SELECT codigoAccion FROM permisos")->fetchAll(PDO::FETCH_COLUMN);
                $permisos = array_merge($permisos, $todosCodigos ?: []);
            } catch (Exception $e) {}
            $permisos = array_merge($permisos, [
                'ADMIN_FULL',
                'OWNER_FULL',
                'MANAGE_ADMINS',
                'MANAGE_OWNERS',
                'SYSTEM_BACKUP',
                'RBAC_COMPOSITE_ADMIN',
            ]);
        } elseif ($user['esAdmin'] || $arbol->tienePermiso('ADMIN_FULL')) {
            $permisos = array_merge($permisos, [
                'POST_CREATE',
                'POST_REPLY',
                'RATE_UNIVERSITY',
                'MODERATE_CONTENT',
                'MANAGE_USERS',
                'SEND_DIRECT_MESSAGE',
                'VIEW_INSTITUTION_METRICS',
                'OFFICIAL_BADGE',
                'DELETE_ANY_POST',
                'ADMIN_FULL'
            ]);
        } elseif ((int)$user['idRol'] === 3 || $user['tipoPerfil'] === 'Moderador') {
            $permisos[] = 'MODERATE_CONTENT';
            $permisos[] = 'DELETE_ANY_POST';
            $permisos[] = 'VIEW_INSTITUTION_METRICS';
        }

        return array_values(array_unique($permisos));
    }

    public function tienePermiso(int $idUsuario, string $codigoAccion): bool {
        $arbol = $this->construirArbolCompositeUsuario($idUsuario);
        if ($arbol->tienePermiso($codigoAccion)) {
            return true;
        }
        $permisos = $this->obtenerPermisosUsuario($idUsuario);
        return in_array($codigoAccion, $permisos, true)
            || in_array('OWNER_FULL', $permisos, true)
            || in_array('ADMIN_FULL', $permisos, true);
    }

    public function obtenerRoles(): array {
        $this->asegurarTablasRbac();
        return $this->db->query("SELECT * FROM roles ORDER BY idRol ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function crearRol(string $nombreRol, ?int $idActor = null): int {
        $nombreLimpio = trim($nombreRol);
        $stmt = $this->db->prepare("INSERT INTO roles (nombreRol) VALUES (:nombre)");
        $stmt->execute([':nombre' => $nombreLimpio]);
        $id = (int)$this->db->lastInsertId();
        (new AuditoriaRepository())->registrar(
            $idActor,
            'ALTA_ROL',
            "Rol '{$nombreLimpio}' (#{$id}) creado",
            'roles',
            null,
            null,
            json_encode(['idRol' => $id, 'nombreRol' => $nombreLimpio], JSON_UNESCAPED_UNICODE)
        );
        return $id;
    }

    public function actualizarRol(int $idRol, string $nombreRol, ?int $idActor = null): bool {
        $stmtOld = $this->db->prepare("SELECT * FROM roles WHERE idRol = :id LIMIT 1");
        $stmtOld->execute([':id' => $idRol]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$old) return false;
        if (($old['nombreRol'] ?? '') === 'Dueño' && trim($nombreRol) !== 'Dueño') {
            throw new DomainException("No se puede renombrar el rol supremo Dueño.");
        }

        $nombreLimpio = trim($nombreRol);
        $stmt = $this->db->prepare("UPDATE roles SET nombreRol = :nombre WHERE idRol = :id");
        $ok = $stmt->execute([':nombre' => $nombreLimpio, ':id' => $idRol]);
        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'MODIFICAR_ROL',
                "Rol #{$idRol} actualizado a '{$nombreLimpio}'",
                'roles',
                null,
                json_encode($old, JSON_UNESCAPED_UNICODE),
                json_encode(['idRol' => $idRol, 'nombreRol' => $nombreLimpio], JSON_UNESCAPED_UNICODE)
            );
        }
        return $ok;
    }

    public function eliminarRol(int $idRol, ?int $idActor = null): bool {
        $stmtOld = $this->db->prepare("SELECT * FROM roles WHERE idRol = :id LIMIT 1");
        $stmtOld->execute([':id' => $idRol]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$old) return false;

        if (in_array($idRol, [1, 2, 3], true) || ($old['nombreRol'] ?? '') === 'Dueño') {
            throw new DomainException("No se puede eliminar un rol base o protegido del sistema ('{$old['nombreRol']}').");
        }

        $stmt = $this->db->prepare("DELETE FROM roles WHERE idRol = :id");
        $ok = $stmt->execute([':id' => $idRol]) && $stmt->rowCount() > 0;
        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'BAJA_ROL',
                "Rol #{$idRol} ('{$old['nombreRol']}') eliminado",
                'roles',
                null,
                json_encode($old, JSON_UNESCAPED_UNICODE),
                json_encode(['eliminado' => true])
            );
        }
        return $ok;
    }

    public function asegurarTablasRbac(): void {
        if ($this->rbacVerificado) {
            return;
        }
        $this->rbacVerificado = true;
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `grupos_permiso_permisos` (
                  `idGrupoPermiso` INT(11) NOT NULL,
                  `idPermiso`      INT(11) NOT NULL,
                  PRIMARY KEY (`idGrupoPermiso`, `idPermiso`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            try {
                $colsGp = $this->db->query("SHOW COLUMNS FROM `grupos_permiso` LIKE 'idGrupoPadre'")->fetchAll(PDO::FETCH_ASSOC);
                if (empty($colsGp)) {
                    $this->db->exec("ALTER TABLE `grupos_permiso` ADD COLUMN `idGrupoPadre` INT(11) DEFAULT NULL");
                }
            } catch (Exception $e) {}

            $cntPerms = (int)$this->db->query("SELECT COUNT(*) FROM permisos")->fetchColumn();
            if ($cntPerms === 0) {
                $this->db->exec("
                    INSERT IGNORE INTO `permisos` (`idPermiso`, `nombre`, `codigoAccion`) VALUES
                    (1,  'Crear Publicaciones',              'POST_CREATE'),
                    (2,  'Responder Consultas',              'POST_REPLY'),
                    (3,  'Calificar Instituciones',          'RATE_UNIVERSITY'),
                    (4,  'Moderar Contenido',                'MODERATE_CONTENT'),
                    (5,  'Gestionar Usuarios',               'MANAGE_USERS'),
                    (6,  'Enviar Mensajes Directos',         'SEND_DIRECT_MESSAGE'),
                    (7,  'Ver Métricas Institucionales',     'VIEW_INSTITUTION_METRICS'),
                    (8,  'Insignia Oficial Verificada',      'OFFICIAL_BADGE'),
                    (9,  'Eliminar Cualquier Publicación',   'DELETE_ANY_POST'),
                    (10, 'Administración Total del Sistema', 'ADMIN_FULL')
                ");
            }

            $cnt = (int)$this->db->query("SELECT COUNT(*) FROM grupos_permiso_permisos")->fetchColumn();
            if ($cnt === 0) {
                $this->db->exec("
                    INSERT IGNORE INTO `grupos_permiso_permisos` (`idGrupoPermiso`, `idPermiso`) VALUES
                    (1,1),(1,2),(1,3),(1,4),(1,5),(1,6),(1,7),(1,8),(1,9),(1,10),
                    (2,1),(2,2),(2,4),(2,6),(2,9),
                    (3,1),(3,2),(3,3),(3,6),
                    (4,1),(4,2),(4,3),(4,6),(4,7),(4,8)
                ");
            }

            // Saneamiento idempotente en PHP/PDO de cadenas con doble codificación UTF-8 (sin conflicto de colación SQL)
            try {
                $mapaMojibake = [
                    "\xC3\x83\xC2\xB1" => 'ñ',
                    "\xC3\x83\xC2\xA1" => 'á',
                    "\xC3\x83\xC2\xA9" => 'é',
                    "\xC3\x83\xC2\xAD" => 'í',
                    "\xC3\x83\xC2\xB3" => 'ó',
                    "\xC3\x83\xC2\xBA" => 'ú',
                    "\xC3\x83\xC2\x91" => 'Ñ',
                ];
                $objetivos = [
                    ['roles',          'idRol',          'nombreRol'],
                    ['usuarios',       'idUsuario',      'tipoPerfil'],
                    ['grupos_permiso', 'idGrupoPermiso', 'nombre'],
                    ['permisos',       'idPermiso',      'nombre'],
                ];
                foreach ($objetivos as [$tabla, $pk, $col]) {
                    try {
                        $filas = $this->db->query("SELECT `{$pk}`, `{$col}` FROM `{$tabla}` WHERE HEX(`{$col}`) LIKE '%C383%'")
                                          ->fetchAll(PDO::FETCH_ASSOC);
                        if (empty($filas)) {
                            continue;
                        }
                        $stmtUpd = $this->db->prepare("UPDATE `{$tabla}` SET `{$col}` = :val WHERE `{$pk}` = :id");
                        foreach ($filas as $r) {
                            $orig = (string)$r[$col];
                            $clean = strtr($orig, $mapaMojibake);
                            if ($clean === $orig) {
                                continue;
                            }
                            $badId = (int)$r[$pk];
                            try {
                                $stmtUpd->execute([':val' => $clean, ':id' => $badId]);
                            } catch (Exception $dupEx) {
                                if ($tabla === 'roles') {
                                    $stmtFindClean = $this->db->prepare("SELECT idRol FROM roles WHERE nombreRol = :val LIMIT 1");
                                    $stmtFindClean->execute([':val' => $clean]);
                                    $cleanId = (int)$stmtFindClean->fetchColumn();
                                    if ($cleanId > 0 && $cleanId !== $badId) {
                                        $this->db->prepare("UPDATE usuarios SET idRol = :cleanId WHERE idRol = :badId")
                                                 ->execute([':cleanId' => $cleanId, ':badId' => $badId]);
                                        $this->db->prepare("DELETE FROM roles WHERE idRol = :badId")
                                                 ->execute([':badId' => $badId]);
                                    }
                                }
                            }
                        }
                    } catch (Exception $e) {}
                }
            } catch (Exception $e) {}

            // Deduplicación idempotente de grupos_permiso con el mismo nombre (ej. 'Dueños del Sistema' heredado)
            try {
                $dups = $this->db->query("SELECT nombre, MIN(idGrupoPermiso) AS keepId, COUNT(*) AS cnt FROM grupos_permiso GROUP BY nombre HAVING cnt > 1")
                                 ->fetchAll(PDO::FETCH_ASSOC);
                foreach ($dups as $dup) {
                    $keepId = (int)$dup['keepId'];
                    $stmtOtros = $this->db->prepare("SELECT idGrupoPermiso FROM grupos_permiso WHERE nombre = :n AND idGrupoPermiso <> :keep");
                    $stmtOtros->execute([':n' => $dup['nombre'], ':keep' => $keepId]);
                    $otros = $stmtOtros->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($otros as $badGidRaw) {
                        $badGid = (int)$badGidRaw;
                        if ($badGid <= 0 || $badGid === $keepId) {
                            continue;
                        }
                        $stmtUsersDup = $this->db->prepare("SELECT idUsuario, fechaAsignacion, asignadoPor FROM detalle_grupo_permiso WHERE idGrupoPermiso = :bad");
                        $stmtUsersDup->execute([':bad' => $badGid]);
                        $stmtInsDgp = $this->db->prepare("INSERT IGNORE INTO detalle_grupo_permiso (idUsuario, idGrupoPermiso, fechaAsignacion, asignadoPor) VALUES (:u, :keep, :f, :a)");
                        foreach ($stmtUsersDup->fetchAll(PDO::FETCH_ASSOC) as $ud) {
                            $stmtInsDgp->execute([
                                ':u'    => (int)$ud['idUsuario'],
                                ':keep' => $keepId,
                                ':f'    => $ud['fechaAsignacion'] ?: date('Y-m-d H:i:s'),
                                ':a'    => $ud['asignadoPor'] ?: 'Sistema'
                            ]);
                        }
                        $this->db->prepare("DELETE FROM detalle_grupo_permiso WHERE idGrupoPermiso = :bad")->execute([':bad' => $badGid]);
                        $this->db->prepare("INSERT IGNORE INTO grupos_permiso_permisos (idGrupoPermiso, idPermiso) SELECT :keep, idPermiso FROM grupos_permiso_permisos WHERE idGrupoPermiso = :bad")
                                 ->execute([':keep' => $keepId, ':bad' => $badGid]);
                        $this->db->prepare("DELETE FROM grupos_permiso_permisos WHERE idGrupoPermiso = :bad")->execute([':bad' => $badGid]);
                        $this->db->prepare("UPDATE grupos_permiso SET idGrupoPadre = :keep WHERE idGrupoPadre = :bad")->execute([':keep' => $keepId, ':bad' => $badGid]);
                        $this->db->prepare("DELETE FROM grupos_permiso WHERE idGrupoPermiso = :bad")->execute([':bad' => $badGid]);
                    }
                }
            } catch (Exception $e) {}

            // Asegurar permiso supremo OWNER_FULL y rol Dueño (solo si aún no existen)
            $stmtOwnerPerm = $this->db->prepare("SELECT idPermiso FROM permisos WHERE codigoAccion = 'OWNER_FULL' LIMIT 1");
            $stmtOwnerPerm->execute();
            $idPermOwner = (int)$stmtOwnerPerm->fetchColumn();
            if ($idPermOwner === 0) {
                $extras = [
                    ['Control Supremo de Dueño del Sistema', 'OWNER_FULL'],
                    ['Gestionar Administradores',            'MANAGE_ADMINS'],
                    ['Gestionar Dueños del Sistema',         'MANAGE_OWNERS'],
                    ['Generar Resguardos SQL',               'SYSTEM_BACKUP'],
                    ['Administrar Jerarquía RBAC Composite', 'RBAC_COMPOSITE_ADMIN'],
                ];
                $stmtInsPerm = $this->db->prepare("INSERT IGNORE INTO permisos (nombre, codigoAccion) VALUES (:n, :c)");
                foreach ($extras as $ex) {
                    $stmtInsPerm->execute([':n' => $ex[0], ':c' => $ex[1]]);
                }
                $stmtOwnerPerm->execute();
                $idPermOwner = (int)$stmtOwnerPerm->fetchColumn();
            }

            $stmtRolDueno = $this->db->prepare("SELECT idRol FROM roles WHERE nombreRol = 'Dueño' LIMIT 1");
            $stmtRolDueno->execute();
            $idRolDueno = (int)$stmtRolDueno->fetchColumn();
            if ($idRolDueno === 0) {
                try {
                    $this->db->exec("INSERT INTO roles (idRol, nombreRol) VALUES (7, 'Dueño')");
                    $idRolDueno = 7;
                } catch (Exception $e) {
                    $this->db->exec("INSERT IGNORE INTO roles (nombreRol) VALUES ('Dueño')");
                    $stmtRolDueno->execute();
                    $idRolDueno = (int)$stmtRolDueno->fetchColumn();
                }
            }

            // Asegurar grupo compuesto 'Dueños del Sistema' heredando grupo 1 (Administradores Generales)
            $stmtGrpDueno = $this->db->prepare("SELECT idGrupoPermiso FROM grupos_permiso WHERE nombre = 'Dueños del Sistema' LIMIT 1");
            $stmtGrpDueno->execute();
            $idGrpDueno = (int)$stmtGrpDueno->fetchColumn();
            $grupoDuenoRecienCreado = false;
            if ($idGrpDueno === 0) {
                $grupoDuenoRecienCreado = true;
                try {
                    $stmtInsGrp = $this->db->prepare("INSERT INTO grupos_permiso (nombre, descripcion, idGrupoPadre) VALUES ('Dueños del Sistema', 'Propietarios con derechos aumentados (hereda Composite de Administradores Generales)', 1)");
                    $stmtInsGrp->execute();
                    $idGrpDueno = (int)$this->db->lastInsertId();
                } catch (Exception $e) {
                    $stmtInsGrp = $this->db->prepare("INSERT INTO grupos_permiso (nombre, descripcion) VALUES ('Dueños del Sistema', 'Propietarios con derechos aumentados')");
                    $stmtInsGrp->execute();
                    $idGrpDueno = (int)$this->db->lastInsertId();
                }
                $codigosOwner = ['OWNER_FULL', 'MANAGE_ADMINS', 'MANAGE_OWNERS', 'SYSTEM_BACKUP', 'RBAC_COMPOSITE_ADMIN'];
                $inClause = "'" . implode("','", $codigosOwner) . "'";
                $idsPermsOwner = $this->db->query("SELECT idPermiso FROM permisos WHERE codigoAccion IN ({$inClause})")->fetchAll(PDO::FETCH_COLUMN);
                $stmtLink = $this->db->prepare("INSERT IGNORE INTO grupos_permiso_permisos (idGrupoPermiso, idPermiso) VALUES (:g, :p)");
                foreach ($idsPermsOwner as $pid) {
                    $stmtLink->execute([':g' => $idGrpDueno, ':p' => (int)$pid]);
                }
            }

            // Promover inicialmente al propietario definido por APP_OWNER_EMAIL (o al primer Administrador si aún no existe ningún Dueño)
            if ($grupoDuenoRecienCreado && $idRolDueno > 0 && $idGrpDueno > 0) {
                $cntDuenos = (int)$this->db->query("SELECT COUNT(*) FROM usuarios WHERE idRol = {$idRolDueno} OR tipoPerfil = 'Dueño'")->fetchColumn();
                if ($cntDuenos === 0) {
                    $ownerEmail = strtolower(trim((string)(getenv('APP_OWNER_EMAIL') ?: '')));
                    $idOwner = 0;
                    if ($ownerEmail !== '') {
                        $stmtOwner = $this->db->prepare("SELECT idUsuario FROM usuarios WHERE LOWER(email) = :email LIMIT 1");
                        $stmtOwner->execute([':email' => $ownerEmail]);
                        $idOwner = (int)$stmtOwner->fetchColumn();
                    }
                    if ($idOwner <= 0) {
                        $stmtAdmin = $this->db->prepare("SELECT idUsuario FROM usuarios WHERE idRol = 1 ORDER BY idUsuario ASC LIMIT 1");
                        $stmtAdmin->execute();
                        $idOwner = (int)$stmtAdmin->fetchColumn();
                    }
                    if ($idOwner > 0) {
                        $this->db->prepare("UPDATE usuarios SET idRol = :rol, tipoPerfil = 'Dueño' WHERE idUsuario = :id")
                                 ->execute([':rol' => $idRolDueno, ':id' => $idOwner]);
                        foreach ([$idGrpDueno, 1, 3] as $gid) {
                            $this->vincularGrupoSiNoExiste($idOwner, (int)$gid);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            error_log("asegurarTablasRbac: " . $e->getMessage());
        }
    }

    private function vincularGrupoSiNoExiste(int $idUsuario, int $idGrupoPermiso): void {
        $stmtChk = $this->db->prepare("SELECT COUNT(*) FROM detalle_grupo_permiso WHERE idUsuario = :u AND idGrupoPermiso = :g");
        $stmtChk->execute([':u' => $idUsuario, ':g' => $idGrupoPermiso]);
        if ((int)$stmtChk->fetchColumn() === 0) {
            $stmtIns = $this->db->prepare("INSERT INTO detalle_grupo_permiso (idUsuario, idGrupoPermiso, fechaAsignacion) VALUES (:u, :g, NOW())");
            $stmtIns->execute([':u' => $idUsuario, ':g' => $idGrupoPermiso]);
        }
    }

    public function obtenerPermisosCatalogo(): array {
        $this->asegurarTablasRbac();
        try {
            return $this->db->query("SELECT * FROM permisos ORDER BY idPermiso ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return [];
        }
    }

    public function crearPermiso(string $nombre, string $codigoAccion, ?int $idActor = null): int {
        $nombreLimpio = trim($nombre);
        $codigoLimpio = strtoupper(trim($codigoAccion));
        $stmt = $this->db->prepare("INSERT INTO permisos (nombre, codigoAccion) VALUES (:nombre, :codigo)");
        $stmt->execute([':nombre' => $nombreLimpio, ':codigo' => $codigoLimpio]);
        $id = (int)$this->db->lastInsertId();
        (new AuditoriaRepository())->registrar(
            $idActor,
            'ALTA_PERMISO',
            "Permiso '{$codigoLimpio}' (#{$id}) creado",
            'permisos',
            null,
            null,
            json_encode(['idPermiso' => $id, 'nombre' => $nombreLimpio, 'codigoAccion' => $codigoLimpio], JSON_UNESCAPED_UNICODE)
        );
        return $id;
    }

    public function actualizarPermiso(int $idPermiso, string $nombre, string $codigoAccion, ?int $idActor = null): bool {
        $stmtOld = $this->db->prepare("SELECT * FROM permisos WHERE idPermiso = :id LIMIT 1");
        $stmtOld->execute([':id' => $idPermiso]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$old) return false;

        $nombreLimpio = trim($nombre);
        $codigoLimpio = strtoupper(trim($codigoAccion));
        $origCode = $old['codigoAccion'] ?? '';
        if (in_array($origCode, ['ADMIN_FULL', 'OWNER_FULL'], true) && $codigoLimpio !== $origCode) {
            throw new DomainException("No se puede modificar el código del permiso crítico {$origCode}.");
        }
        $stmt = $this->db->prepare("UPDATE permisos SET nombre = :nombre, codigoAccion = :codigo WHERE idPermiso = :id");
        $ok = $stmt->execute([':nombre' => $nombreLimpio, ':codigo' => $codigoLimpio, ':id' => $idPermiso]);
        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'MODIFICAR_PERMISO',
                "Permiso #{$idPermiso} ('{$codigoLimpio}') actualizado",
                'permisos',
                null,
                json_encode($old, JSON_UNESCAPED_UNICODE),
                json_encode(['idPermiso' => $idPermiso, 'nombre' => $nombreLimpio, 'codigoAccion' => $codigoLimpio], JSON_UNESCAPED_UNICODE)
            );
        }
        return $ok;
    }

    public function eliminarPermiso(int $idPermiso, ?int $idActor = null): bool {
        $stmtOld = $this->db->prepare("SELECT * FROM permisos WHERE idPermiso = :id LIMIT 1");
        $stmtOld->execute([':id' => $idPermiso]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$old) return false;
        if (in_array($old['codigoAccion'] ?? '', ['ADMIN_FULL', 'OWNER_FULL'], true)) {
            throw new DomainException("No se puede eliminar el permiso crítico {$old['codigoAccion']}.");
        }

        $stmt = $this->db->prepare("DELETE FROM permisos WHERE idPermiso = :id");
        $ok = $stmt->execute([':id' => $idPermiso]) && $stmt->rowCount() > 0;
        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'BAJA_PERMISO',
                "Permiso #{$idPermiso} ('{$old['codigoAccion']}') eliminado",
                'permisos',
                null,
                json_encode($old, JSON_UNESCAPED_UNICODE),
                json_encode(['eliminado' => true])
            );
        }
        return $ok;
    }

    /**
     * Obtiene los grupos de permisos con sus permisos directos, heredados por Composite y cantidad de usuarios.
     */
    public function obtenerGruposPermiso(): array {
        $this->asegurarTablasRbac();
        $grupos = $this->db->query("SELECT * FROM grupos_permiso ORDER BY idGrupoPermiso ASC")->fetchAll(PDO::FETCH_ASSOC);
        $nombresById = [];
        $nodos = [];
        foreach ($grupos as $row) {
            $idG = (int)$row['idGrupoPermiso'];
            $nombresById[$idG] = $row['nombre'];
            $idPadre = !empty($row['idGrupoPadre']) ? (int)$row['idGrupoPadre'] : null;
            $nodos[$idG] = new GrupoPermiso((string)$row['nombre'], (string)($row['descripcion'] ?? ''), $idG, $idPadre);
        }

        // Hidratar nodos Composite para resolver también permisos efectivos/heredados
        try {
            $rowsRel = $this->db->query("
                SELECT gpp.idGrupoPermiso, p.idPermiso, p.nombre, p.codigoAccion
                FROM grupos_permiso_permisos gpp
                INNER JOIN permisos p ON gpp.idPermiso = p.idPermiso
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsRel as $rel) {
                $idG = (int)$rel['idGrupoPermiso'];
                if (isset($nodos[$idG])) {
                    $nodos[$idG]->agregarComponente(new Permiso((string)$rel['nombre'], (string)$rel['codigoAccion'], (int)$rel['idPermiso']));
                }
            }
            foreach ($grupos as $row) {
                $idG = (int)$row['idGrupoPermiso'];
                $idPadre = !empty($row['idGrupoPadre']) ? (int)$row['idGrupoPadre'] : 0;
                if ($idPadre > 0 && $idPadre !== $idG && isset($nodos[$idG], $nodos[$idPadre])) {
                    $nodos[$idG]->agregarComponente($nodos[$idPadre]);
                }
            }
        } catch (Exception $e) {}

        foreach ($grupos as &$g) {
            $idGrupo = (int)$g['idGrupoPermiso'];
            $idPadre = !empty($g['idGrupoPadre']) ? (int)$g['idGrupoPadre'] : null;
            $g['idGrupoPadre']     = $idPadre;
            $g['nombreGrupoPadre'] = ($idPadre && isset($nombresById[$idPadre])) ? $nombresById[$idPadre] : null;
            $g['totalUsuarios']    = 0;
            $g['permisos']         = [];
            $g['codigosEfectivos'] = isset($nodos[$idGrupo]) ? $nodos[$idGrupo]->obtenerCodigosPermiso() : [];

            try {
                $stmtCount = $this->db->prepare("SELECT COUNT(DISTINCT idUsuario) FROM detalle_grupo_permiso WHERE idGrupoPermiso = :id");
                $stmtCount->execute([':id' => $idGrupo]);
                $g['totalUsuarios'] = (int)$stmtCount->fetchColumn();
            } catch (Exception $e) {}

            try {
                $stmtPerms = $this->db->prepare("
                    SELECT p.idPermiso, p.nombre, p.codigoAccion
                    FROM grupos_permiso_permisos gpp
                    INNER JOIN permisos p ON gpp.idPermiso = p.idPermiso
                    WHERE gpp.idGrupoPermiso = :id
                    ORDER BY p.idPermiso ASC
                ");
                $stmtPerms->execute([':id' => $idGrupo]);
                $g['permisos'] = $stmtPerms->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {}
        }
        return $grupos;
    }

    /**
     * Crea un nuevo grupo de permisos (compuesto Composite opcional vía idGrupoPadre).
     */
    public function crearGrupoPermiso(string $nombre, string $descripcion, array $idsPermisos = [], ?int $idActor = null, ?int $idGrupoPadre = null): array {
        $this->asegurarTablasRbac();
        $padreVal = ($idGrupoPadre && $idGrupoPadre > 0) ? $idGrupoPadre : null;
        try {
            $stmt = $this->db->prepare("INSERT INTO grupos_permiso (nombre, descripcion, idGrupoPadre) VALUES (:nombre, :desc, :padre)");
            $stmt->execute([':nombre' => trim($nombre), ':desc' => trim($descripcion), ':padre' => $padreVal]);
        } catch (Exception $e) {
            $stmt = $this->db->prepare("INSERT INTO grupos_permiso (nombre, descripcion) VALUES (:nombre, :desc)");
            $stmt->execute([':nombre' => trim($nombre), ':desc' => trim($descripcion)]);
        }
        $idGrupo = (int)$this->db->lastInsertId();

        $this->sincronizarPermisosDeGrupo($idGrupo, $idsPermisos);

        $valorNuevo = json_encode(['idGrupoPermiso' => $idGrupo, 'nombre' => $nombre, 'idGrupoPadre' => $padreVal, 'permisos' => $idsPermisos], JSON_UNESCAPED_UNICODE);
        (new AuditoriaRepository())->registrar(
            $idActor,
            'CREAR_GRUPO_PERMISO',
            "Grupo de permiso '{$nombre}' (#{$idGrupo}) creado",
            'grupos_permiso',
            null,
            null,
            $valorNuevo
        );

        return ['idGrupoPermiso' => $idGrupo, 'nombre' => $nombre, 'descripcion' => $descripcion, 'idGrupoPadre' => $padreVal];
    }

    /**
     * Modifica un grupo de permisos existente, su grupo padre Composite y sus permisos asociados.
     */
    public function actualizarGrupoPermiso(int $idGrupo, string $nombre, string $descripcion, array $idsPermisos = [], ?int $idActor = null, ?int $idGrupoPadre = null): bool {
        $this->asegurarTablasRbac();
        $stmtOld = $this->db->prepare("SELECT * FROM grupos_permiso WHERE idGrupoPermiso = :id LIMIT 1");
        $stmtOld->execute([':id' => $idGrupo]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $padreVal = ($idGrupoPadre && $idGrupoPadre > 0 && $idGrupoPadre !== $idGrupo) ? $idGrupoPadre : null;
        try {
            $stmt = $this->db->prepare("UPDATE grupos_permiso SET nombre = :nombre, descripcion = :desc, idGrupoPadre = :padre WHERE idGrupoPermiso = :id");
            $ok = $stmt->execute([':nombre' => trim($nombre), ':desc' => trim($descripcion), ':padre' => $padreVal, ':id' => $idGrupo]);
        } catch (Exception $e) {
            $stmt = $this->db->prepare("UPDATE grupos_permiso SET nombre = :nombre, descripcion = :desc WHERE idGrupoPermiso = :id");
            $ok = $stmt->execute([':nombre' => trim($nombre), ':desc' => trim($descripcion), ':id' => $idGrupo]);
        }

        $this->sincronizarPermisosDeGrupo($idGrupo, $idsPermisos);

        $valorOrig = $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null;
        $valorNuevo = json_encode(['idGrupoPermiso' => $idGrupo, 'nombre' => $nombre, 'descripcion' => $descripcion, 'idGrupoPadre' => $padreVal, 'permisos' => $idsPermisos], JSON_UNESCAPED_UNICODE);
        (new AuditoriaRepository())->registrar(
            $idActor,
            'MODIFICAR_GRUPO_PERMISO',
            "Grupo de permiso #{$idGrupo} ('{$nombre}') actualizado",
            'grupos_permiso',
            null,
            $valorOrig,
            $valorNuevo
        );

        return $ok;
    }

    /**
     * Elimina un grupo de permisos.
     */
    public function eliminarGrupoPermiso(int $idGrupo, ?int $idActor = null): bool {
        $stmtOld = $this->db->prepare("SELECT * FROM grupos_permiso WHERE idGrupoPermiso = :id LIMIT 1");
        $stmtOld->execute([':id' => $idGrupo]);
        $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$old) return false;

        if ($idGrupo === 1 || ($old['nombre'] ?? '') === 'Dueños del Sistema') {
            throw new DomainException("No se puede eliminar un grupo base del sistema ('{$old['nombre']}').");
        }

        $stmt = $this->db->prepare("DELETE FROM grupos_permiso WHERE idGrupoPermiso = :id");
        $ok = $stmt->execute([':id' => $idGrupo]);

        if ($ok) {
            $valorOrig = json_encode($old, JSON_UNESCAPED_UNICODE);
            (new AuditoriaRepository())->registrar(
                $idActor,
                'ELIMINAR_GRUPO_PERMISO',
                "Grupo de permiso #{$idGrupo} eliminado",
                'grupos_permiso',
                null,
                $valorOrig,
                json_encode(['eliminado' => true])
            );
        }
        return $ok;
    }

    private function sincronizarPermisosDeGrupo(int $idGrupo, array $idsPermisos): void {
        try {
            $stmtDel = $this->db->prepare("DELETE FROM grupos_permiso_permisos WHERE idGrupoPermiso = :id");
            $stmtDel->execute([':id' => $idGrupo]);

            if (!empty($idsPermisos)) {
                $stmtIns = $this->db->prepare("INSERT IGNORE INTO grupos_permiso_permisos (idGrupoPermiso, idPermiso) VALUES (:g, :p)");
                foreach ($idsPermisos as $idP) {
                    $idPermiso = (int)$idP;
                    if ($idPermiso > 0) {
                        $stmtIns->execute([':g' => $idGrupo, ':p' => $idPermiso]);
                    }
                }
            }
        } catch (Exception $e) {
            // Si la tabla grupos_permiso_permisos no existe en algún entorno antiguo, continúa sin romper
        }
    }

    /**
     * Vincula un usuario a un grupo adicional sin sobrescribir los anteriores (1 usuario -> N grupos).
     */
    public function asignarGrupoAUsuario(int $idUsuario, int $idGrupoPermiso, ?int $idActor = null): bool {
        $stmtChk = $this->db->prepare("SELECT COUNT(*) FROM detalle_grupo_permiso WHERE idUsuario = :u AND idGrupoPermiso = :g");
        $stmtChk->execute([':u' => $idUsuario, ':g' => $idGrupoPermiso]);
        if ((int)$stmtChk->fetchColumn() > 0) {
            $stmtUpd = $this->db->prepare("UPDATE detalle_grupo_permiso SET fechaAsignacion = NOW() WHERE idUsuario = :u AND idGrupoPermiso = :g");
            return $stmtUpd->execute([':u' => $idUsuario, ':g' => $idGrupoPermiso]);
        }

        $stmt = $this->db->prepare("
            INSERT INTO detalle_grupo_permiso (idUsuario, idGrupoPermiso, fechaAsignacion)
            VALUES (:user, :grupo, NOW())
        ");
        $ok = $stmt->execute([':user' => $idUsuario, ':grupo' => $idGrupoPermiso]);
        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'ASIGNAR_GRUPO_PERMISO',
                "Usuario ID {$idUsuario} vinculado al grupo {$idGrupoPermiso}",
                'detalle_grupo_permiso',
                null,
                null,
                json_encode(['idUsuario' => $idUsuario, 'idGrupoPermiso' => $idGrupoPermiso])
            );
        }
        return $ok;
    }

    /**
     * Desvincula uno de los grupos asignados a un usuario conservando sus demás grupos.
     */
    public function revocarGrupoDeUsuario(int $idUsuario, int $idGrupoPermiso, ?int $idActor = null): bool {
        $stmt = $this->db->prepare("DELETE FROM detalle_grupo_permiso WHERE idUsuario = :u AND idGrupoPermiso = :g");
        $ok = $stmt->execute([':u' => $idUsuario, ':g' => $idGrupoPermiso]) && $stmt->rowCount() > 0;
        if ($ok) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'REVOCAR_GRUPO_PERMISO',
                "Grupo #{$idGrupoPermiso} desvinculado del usuario #{$idUsuario}",
                'detalle_grupo_permiso',
                null,
                json_encode(['idUsuario' => $idUsuario, 'idGrupoPermiso' => $idGrupoPermiso]),
                json_encode(['revocado' => true])
            );
        }
        return $ok;
    }

    /**
     * Sincroniza la lista múltiple de grupos RBAC de un usuario.
     */
    public function sincronizarGruposUsuario(int $idUsuario, array $idsGrupos, ?int $idActor = null): void {
        $stmtOld = $this->db->prepare("SELECT idGrupoPermiso FROM detalle_grupo_permiso WHERE idUsuario = :u");
        $stmtOld->execute([':u' => $idUsuario]);
        $prev = array_map('intval', $stmtOld->fetchAll(PDO::FETCH_COLUMN));

        $nuevos = array_values(array_unique(array_filter(array_map('intval', $idsGrupos), static fn($v) => $v > 0)));
        $this->db->prepare("DELETE FROM detalle_grupo_permiso WHERE idUsuario = :u")->execute([':u' => $idUsuario]);

        $stmtIns = $this->db->prepare("INSERT INTO detalle_grupo_permiso (idUsuario, idGrupoPermiso, fechaAsignacion) VALUES (:u, :g, NOW())");
        foreach ($nuevos as $gid) {
            $stmtIns->execute([':u' => $idUsuario, ':g' => $gid]);
        }

        if ($prev !== $nuevos) {
            (new AuditoriaRepository())->registrar(
                $idActor,
                'SINCRONIZAR_GRUPOS_USUARIO',
                "Grupos múltiples del usuario #{$idUsuario} actualizados",
                'detalle_grupo_permiso',
                null,
                json_encode($prev),
                json_encode($nuevos)
            );
        }
    }

    /**
     * Valida derechos jerárquicos aumentados del rol Dueño vs Administrador común.
     */
    public function verificarAutoridadSobreUsuario(int $idObjetivo, ?int $idActor, ?int $nuevoIdRol = null, ?string $nuevoTipoPerfil = null): void {
        $target = $this->obtenerResumenUsuarioSeguridad($idObjetivo);
        if (!$target) {
            return;
        }
        $actorEsDueno = ($idActor !== null && $idActor > 0) ? $this->esUsuarioDueno($idActor) : false;
        $idRolDueno   = $this->obtenerRolDuenoId();

        if ($target['esDueno'] && !$actorEsDueno) {
            throw new DomainException("Acceso denegado: Solo un Dueño del sistema puede modificar o gestionar cuentas de Dueño.");
        }

        $targetEsAdmin = ((int)$target['idRol'] === 1 || $target['tipoPerfil'] === 'Administrador');
        if ($targetEsAdmin && !$target['esDueno'] && !$actorEsDueno && $idActor !== $idObjetivo) {
            throw new DomainException("Privilegio insuficiente: Solo el rol Dueño puede modificar, bloquear, resetear o cambiar el rol de un Administrador.");
        }

        $intentaPromoverDueno = ($nuevoIdRol !== null && $nuevoIdRol === $idRolDueno) || ($nuevoTipoPerfil === 'Dueño');
        if ($intentaPromoverDueno && !$actorEsDueno) {
            throw new DomainException("Solo un Dueño del sistema puede asignar el rol o perfil Dueño.");
        }
    }
}
