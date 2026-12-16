<?php
require_once __DIR__ . '/../Models/Auditoria.php';
require_once __DIR__ . '/SeguridadRepository.php';

class AuditoriaRepository {
    private $db;

    public function __construct() {
        $this->db = db::getInstance()->getConnection();
    }

    private function asegurarEsquemaAuditoria(): void {
        $alters = [
            "ALTER TABLE log_auditoria MODIFY COLUMN idUsuario INT(11) DEFAULT NULL",
            "ALTER TABLE log_auditoria MODIFY COLUMN tablaAfectada VARCHAR(60) DEFAULT 'general'",
            "ALTER TABLE log_auditoria MODIFY COLUMN accion VARCHAR(80) NOT NULL",
            "ALTER TABLE log_auditoria ADD COLUMN valorNuevo TEXT DEFAULT NULL",
            "ALTER TABLE log_auditoria ADD COLUMN detalle TEXT DEFAULT NULL",
            "ALTER TABLE log_auditoria ADD COLUMN ip VARCHAR(45) DEFAULT NULL",
        ];
        foreach ($alters as $sql) {
            try {
                $this->db->exec($sql);
            } catch (Exception $e) {}
        }
    }

    /**
     * Registra un evento de trazabilidad en `log_auditoria`.
     * Incluye soporte para estado original (`valorOriginal`) y transformaciones (`valorNuevo`).
     */
    public function registrar(
        ?int $idUsuario,
        string $accion,
        string $detalle = '',
        string $tablaAfectada = 'general',
        ?string $ip = null,
        ?string $valorOriginal = null,
        ?string $valorNuevo = null
    ): void {
        $ipAddr = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $uid = ($idUsuario && $idUsuario > 0) ? $idUsuario : null;

        $sqlMain = "INSERT INTO log_auditoria (idUsuario, tablaAfectada, accion, valorOriginal, valorNuevo, detalle, fechaHora, ip)
                    VALUES (:uid, :tabla, :accion, :valOrig, :valNuevo, :detalle, NOW(), :ip)";
        $paramsMain = [
            ':uid'      => $uid,
            ':tabla'    => $tablaAfectada,
            ':accion'   => $accion,
            ':valOrig'  => $valorOriginal,
            ':valNuevo' => $valorNuevo,
            ':detalle'  => $detalle,
            ':ip'       => $ipAddr,
        ];

        try {
            $stmt = $this->db->prepare($sqlMain);
            $stmt->execute($paramsMain);
        } catch (Exception $e) {
            $this->asegurarEsquemaAuditoria();
            try {
                $stmt = $this->db->prepare($sqlMain);
                $stmt->execute($paramsMain);
            } catch (Exception $inner) {
                $valConsolidated = $valorOriginal ?? $detalle;
                if ($valorNuevo !== null) {
                    $valConsolidated = "Antes: " . ($valorOriginal ?? 'N/A') . " | Después: " . $valorNuevo . " | " . $detalle;
                }
                try {
                    $stmtLegacy = $this->db->prepare("
                        INSERT INTO log_auditoria (idUsuario, tablaAfectada, accion, valorOriginal, fechaHora)
                        VALUES (:uid, :tabla, :accion, :valOrig, NOW())
                    ");
                    $stmtLegacy->execute([
                        ':uid'     => $uid ?? 99,
                        ':tabla'   => substr($tablaAfectada, 0, 50),
                        ':accion'  => substr($accion, 0, 20),
                        ':valOrig' => $valConsolidated,
                    ]);
                } catch (Exception $final) {
                    error_log("AuditoriaRepository::registrar error: " . $final->getMessage());
                }
            }
        }
    }

    /**
     * Consulta del historial de auditoría transversal (T06a).
     */
    public function obtenerLogsAuditoria(): array {
        $sql = "SELECT a.*, u.nombre, u.apellido, u.email, u.tipoPerfil
                FROM log_auditoria a
                LEFT JOIN usuarios u ON a.idUsuario = u.idUsuario
                ORDER BY a.idLog DESC
                LIMIT 200";
        $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['detalles']      = $r['detalle'] ?? $r['detalles'] ?? '';
            $r['valorOriginal'] = $r['valorOriginal'] ?? null;
            $r['valorNuevo']    = $r['valorNuevo'] ?? null;
            $r['ip']            = $r['ip'] ?? '127.0.0.1';
        }
        return $rows;
    }

    private function sincronizarIntegridadTabla(string $tabla): void {
        require_once __DIR__ . '/../Services/IntegridadService.php';
        IntegridadService::getInstance()->sincronizarTablaSiInicializada($tabla);
    }

    /**
     * T06b: Recompone una entidad afectada al estado previo registrado en log_auditoria.valorOriginal.
     */
    public function recomponerDesdeAuditoria(int $idLog, ?int $idActor = null): array {
        $stmt = $this->db->prepare("SELECT * FROM log_auditoria WHERE idLog = :id LIMIT 1");
        $stmt->execute([':id' => $idLog]);
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$log) {
            throw new DomainException("Registro de auditoría #{$idLog} no encontrado.");
        }

        $accion  = (string)($log['accion'] ?? '');
        $detalle = (string)($log['detalle'] ?? $log['detalles'] ?? '');
        $rawOrig = $log['valorOriginal'] ?? '';
        $orig    = json_decode((string)$rawOrig, true);
        if (!is_array($orig) || empty($orig)) {
            throw new DomainException("El evento #{$idLog} ({$accion}) no posee valorOriginal JSON válido para recomponer.");
        }

        $segRepo = new SeguridadRepository();
        $tabla   = (string)($log['tablaAfectada'] ?? '');

        if ($accion === 'CAMBIAR_ROL' && isset($orig['idRol'])) {
            if (!preg_match('/#(\d+)/', $detalle, $m)) {
                throw new DomainException("No se pudo identificar el usuario objetivo del log #{$idLog}.");
            }
            $idUsuario = (int)$m[1];
            $idRolOrig = (int)$orig['idRol'];
            $segRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, $idRolOrig, null);

            $stmtCur = $this->db->prepare("SELECT idRol FROM usuarios WHERE idUsuario = :id LIMIT 1");
            $stmtCur->execute([':id' => $idUsuario]);
            $cur = $stmtCur->fetch(PDO::FETCH_ASSOC);
            if (!$cur) {
                throw new DomainException("Usuario #{$idUsuario} no encontrado.");
            }

            $stmtUpd = $this->db->prepare("UPDATE usuarios SET idRol = :rol WHERE idUsuario = :id");
            $stmtUpd->execute([':rol' => $idRolOrig, ':id' => $idUsuario]);

            $this->registrar(
                $idActor,
                'RECOMPONER_AUDITORIA',
                "Recompuesto usuario #{$idUsuario} desde log #{$idLog} ({$accion})",
                'usuarios',
                null,
                json_encode($cur, JSON_UNESCAPED_UNICODE),
                json_encode(['idLogOrigen' => $idLog, 'idRol' => $idRolOrig], JSON_UNESCAPED_UNICODE)
            );
            $this->sincronizarIntegridadTabla('usuarios');
            return [
                'success'          => true,
                'mensaje'          => "Rol de usuario #{$idUsuario} recompuesto al estado previo del log #{$idLog}.",
                'idLogOrigen'      => $idLog,
                'tablaAfectada'    => 'usuarios',
                'estadoRestaurado' => $orig,
            ];
        }

        if (in_array($accion, ['BLOQUEAR_USUARIO', 'REACTIVAR_USUARIO'], true) && isset($orig['estadoCuenta'])) {
            if (!preg_match('/#(\d+)/', $detalle, $m)) {
                throw new DomainException("No se pudo identificar el usuario objetivo del log #{$idLog}.");
            }
            $idUsuario = (int)$m[1];
            $segRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, null, null);

            $stmtCur = $this->db->prepare("SELECT COALESCE(estadoCuenta, 'activo') AS estadoCuenta FROM usuarios WHERE idUsuario = :id LIMIT 1");
            $stmtCur->execute([':id' => $idUsuario]);
            $cur = $stmtCur->fetch(PDO::FETCH_ASSOC);
            if (!$cur) {
                throw new DomainException("Usuario #{$idUsuario} no encontrado.");
            }

            $estadoOrig = (string)$orig['estadoCuenta'];
            $stmtUpd = $this->db->prepare("UPDATE usuarios SET estadoCuenta = :estado WHERE idUsuario = :id");
            $stmtUpd->execute([':estado' => $estadoOrig, ':id' => $idUsuario]);

            $this->registrar(
                $idActor,
                'RECOMPONER_AUDITORIA',
                "Recompuesto estado de cuenta de usuario #{$idUsuario} desde log #{$idLog} ({$accion})",
                'usuarios',
                null,
                json_encode($cur, JSON_UNESCAPED_UNICODE),
                json_encode(['idLogOrigen' => $idLog, 'estadoCuenta' => $estadoOrig], JSON_UNESCAPED_UNICODE)
            );
            $this->sincronizarIntegridadTabla('usuarios');
            return [
                'success'          => true,
                'mensaje'          => "Estado de cuenta de usuario #{$idUsuario} recompuesto a '{$estadoOrig}'.",
                'idLogOrigen'      => $idLog,
                'tablaAfectada'    => 'usuarios',
                'estadoRestaurado' => $orig,
            ];
        }

        if ($accion === 'MODIFICAR_USUARIO_ADMIN') {
            $idUsuario = (int)($orig['idUsuario'] ?? 0);
            if ($idUsuario <= 0 && preg_match('/#(\d+)/', $detalle, $m)) {
                $idUsuario = (int)$m[1];
            }
            if ($idUsuario <= 0) {
                throw new DomainException("No se pudo identificar el usuario objetivo del log #{$idLog}.");
            }
            $idRolOrig = isset($orig['idRol']) ? (int)$orig['idRol'] : null;
            $tipoOrig  = isset($orig['tipoPerfil']) ? (string)$orig['tipoPerfil'] : null;
            $segRepo->verificarAutoridadSobreUsuario($idUsuario, $idActor, $idRolOrig, $tipoOrig);

            $stmtCur = $this->db->prepare("
                SELECT idUsuario, nombre, apellido, email, celular, fNac, tipoPerfil, idRol, idUniversidad, idCarrera,
                       COALESCE(estadoCuenta, 'activo') AS estadoCuenta
                FROM usuarios WHERE idUsuario = :id LIMIT 1
            ");
            $stmtCur->execute([':id' => $idUsuario]);
            $cur = $stmtCur->fetch(PDO::FETCH_ASSOC);
            if (!$cur) {
                throw new DomainException("Usuario #{$idUsuario} no encontrado.");
            }

            $stmtUpd = $this->db->prepare("
                UPDATE usuarios
                SET nombre = :nombre, apellido = :apellido, email = :email, celular = :celular,
                    fNac = :fNac, tipoPerfil = :tipoPerfil, idRol = :idRol,
                    idUniversidad = :idUni, idCarrera = :idCar, estadoCuenta = :estado
                WHERE idUsuario = :id
            ");
            $stmtUpd->execute([
                ':nombre'     => (string)($orig['nombre'] ?? $cur['nombre']),
                ':apellido'   => (string)($orig['apellido'] ?? $cur['apellido']),
                ':email'      => (string)($orig['email'] ?? $cur['email']),
                ':celular'    => array_key_exists('celular', $orig) ? $orig['celular'] : $cur['celular'],
                ':fNac'       => !empty($orig['fNac']) ? $orig['fNac'] : $cur['fNac'],
                ':tipoPerfil' => (string)($orig['tipoPerfil'] ?? $cur['tipoPerfil']),
                ':idRol'      => $idRolOrig ?? (int)$cur['idRol'],
                ':idUni'      => array_key_exists('idUniversidad', $orig) ? ($orig['idUniversidad'] ? (int)$orig['idUniversidad'] : null) : $cur['idUniversidad'],
                ':idCar'      => array_key_exists('idCarrera', $orig) ? ($orig['idCarrera'] ? (int)$orig['idCarrera'] : null) : $cur['idCarrera'],
                ':estado'     => (string)($orig['estadoCuenta'] ?? $cur['estadoCuenta']),
                ':id'         => $idUsuario,
            ]);

            $this->registrar(
                $idActor,
                'RECOMPONER_AUDITORIA',
                "Recompuesto perfil completo de usuario #{$idUsuario} desde log #{$idLog} ({$accion})",
                'usuarios',
                null,
                json_encode($cur, JSON_UNESCAPED_UNICODE),
                json_encode(['idLogOrigen' => $idLog] + $orig, JSON_UNESCAPED_UNICODE)
            );
            $this->sincronizarIntegridadTabla('usuarios');
            return [
                'success'          => true,
                'mensaje'          => "Datos del usuario #{$idUsuario} recompuestos al estado anterior del log #{$idLog}.",
                'idLogOrigen'      => $idLog,
                'tablaAfectada'    => 'usuarios',
                'estadoRestaurado' => $orig,
            ];
        }

        if (in_array($accion, ['DELETE_PUBLICACION', 'CERRAR_PUBLICACION', 'REACTIVAR_PUBLICACION'], true)) {
            $idPub = 0;
            if (preg_match('/Post:\s*(\d+)/i', $detalle, $m)) {
                $idPub = (int)$m[1];
            } elseif (preg_match('/#(\d+)/', $detalle, $m)) {
                $idPub = (int)$m[1];
            }
            if ($idPub <= 0) {
                throw new DomainException("No se pudo identificar la publicación objetivo del log #{$idLog}.");
            }

            $stmtCur = $this->db->prepare("SELECT estado, COALESCE(resuelta, 0) AS resuelta FROM publicaciones WHERE idPublicacion = :id LIMIT 1");
            $stmtCur->execute([':id' => $idPub]);
            $cur = $stmtCur->fetch(PDO::FETCH_ASSOC);
            if (!$cur) {
                throw new DomainException("Publicación #{$idPub} no encontrada.");
            }

            $estadoOrig   = (string)($orig['estado'] ?? $cur['estado'] ?? 'activo');
            $resueltaOrig = isset($orig['resuelta']) ? (int)$orig['resuelta'] : (int)$cur['resuelta'];

            $stmtUpd = $this->db->prepare("UPDATE publicaciones SET estado = :estado, resuelta = :resuelta WHERE idPublicacion = :id");
            $stmtUpd->execute([
                ':estado'   => $estadoOrig,
                ':resuelta' => $resueltaOrig,
                ':id'       => $idPub,
            ]);

            $this->registrar(
                $idActor,
                'RECOMPONER_AUDITORIA',
                "Recompuesta publicación #{$idPub} desde log #{$idLog} ({$accion})",
                $tabla ?: 'publicaciones',
                null,
                json_encode($cur, JSON_UNESCAPED_UNICODE),
                json_encode(['idLogOrigen' => $idLog, 'estado' => $estadoOrig, 'resuelta' => $resueltaOrig], JSON_UNESCAPED_UNICODE)
            );
            $this->sincronizarIntegridadTabla('publicaciones');
            return [
                'success'          => true,
                'mensaje'          => "Publicación #{$idPub} recompuesta al estado anterior del log #{$idLog}.",
                'idLogOrigen'      => $idLog,
                'tablaAfectada'    => 'publicaciones',
                'estadoRestaurado' => $orig,
            ];
        }

        throw new DomainException("La acción '{$accion}' no admite recomposición automática.");
    }
}
