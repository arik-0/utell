<?php
require_once __DIR__ . '/../Repositories/SeguridadRepository.php';
require_once __DIR__ . '/../Repositories/ModeracionRepository.php';
require_once __DIR__ . '/../Repositories/AuditoriaRepository.php';
require_once __DIR__ . '/../Repositories/BackupRepository.php';

class SeguridadService {
    private static $instance = null;
    private SeguridadRepository $repo;
    private ModeracionRepository $moderacionRepo;
    private AuditoriaRepository $auditoriaRepo;
    private BackupRepository $backupRepo;

    private function __construct() {
        $this->repo           = new SeguridadRepository();
        $this->moderacionRepo = new ModeracionRepository($this->repo);
        $this->auditoriaRepo  = new AuditoriaRepository();
        $this->backupRepo     = new BackupRepository();
    }

    private function __clone() {}

    public static function getInstance(): SeguridadService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function obtenerPermisosUsuario(int $idUsuario): array {
        return $this->repo->obtenerPermisosUsuario($idUsuario);
    }

    public function tienePermiso(int $idUsuario, string $codigoAccion): bool {
        return $this->repo->tienePermiso($idUsuario, $codigoAccion);
    }

    public function esUsuarioDueno(int $idUsuario): bool {
        return $this->repo->esUsuarioDueno($idUsuario);
    }

    public function obtenerGruposUsuario(int $idUsuario): array {
        return $this->repo->obtenerGruposUsuario($idUsuario);
    }

    public function obtenerRoles(): array {
        return $this->repo->obtenerRoles();
    }

    public function crearRol(string $nombreRol, ?int $idActor = null): int {
        return $this->repo->crearRol($nombreRol, $idActor);
    }

    public function actualizarRol(int $idRol, string $nombreRol, ?int $idActor = null): bool {
        return $this->repo->actualizarRol($idRol, $nombreRol, $idActor);
    }

    public function eliminarRol(int $idRol, ?int $idActor = null): bool {
        return $this->repo->eliminarRol($idRol, $idActor);
    }

    public function obtenerPermisosCatalogo(): array {
        return $this->repo->obtenerPermisosCatalogo();
    }

    public function crearPermiso(string $nombre, string $codigoAccion, ?int $idActor = null): int {
        return $this->repo->crearPermiso($nombre, $codigoAccion, $idActor);
    }

    public function actualizarPermiso(int $idPermiso, string $nombre, string $codigoAccion, ?int $idActor = null): bool {
        return $this->repo->actualizarPermiso($idPermiso, $nombre, $codigoAccion, $idActor);
    }

    public function eliminarPermiso(int $idPermiso, ?int $idActor = null): bool {
        return $this->repo->eliminarPermiso($idPermiso, $idActor);
    }

    public function obtenerGruposPermiso(): array {
        return $this->repo->obtenerGruposPermiso();
    }

    public function crearGrupoPermiso(string $nombre, string $descripcion, array $idsPermisos = [], ?int $idActor = null, ?int $idGrupoPadre = null): array {
        return $this->repo->crearGrupoPermiso($nombre, $descripcion, $idsPermisos, $idActor, $idGrupoPadre);
    }

    public function actualizarGrupoPermiso(int $idGrupo, string $nombre, string $descripcion, array $idsPermisos = [], ?int $idActor = null, ?int $idGrupoPadre = null): bool {
        return $this->repo->actualizarGrupoPermiso($idGrupo, $nombre, $descripcion, $idsPermisos, $idActor, $idGrupoPadre);
    }

    public function eliminarGrupoPermiso(int $idGrupo, ?int $idActor = null): bool {
        return $this->repo->eliminarGrupoPermiso($idGrupo, $idActor);
    }

    public function asignarGrupo(int $idUsuario, int $idGrupoPermiso, ?int $idActor = null): bool {
        return $this->repo->asignarGrupoAUsuario($idUsuario, $idGrupoPermiso, $idActor);
    }

    public function revocarGrupo(int $idUsuario, int $idGrupoPermiso, ?int $idActor = null): bool {
        return $this->repo->revocarGrupoDeUsuario($idUsuario, $idGrupoPermiso, $idActor);
    }

    public function sincronizarGruposUsuario(int $idUsuario, array $idsGrupos, ?int $idActor = null): void {
        $this->repo->sincronizarGruposUsuario($idUsuario, $idsGrupos, $idActor);
    }

    public function moderarPublicacion(int $idModerador, int $idPublicacion, string $accion, ?string $motivo = null): array {
        return $this->moderacionRepo->moderarPublicacion($idModerador, $idPublicacion, $accion, $motivo);
    }

    public function obtenerPublicacionesModerables(): array {
        return $this->moderacionRepo->obtenerPublicacionesModerables();
    }

    public function obtenerUsuariosAdmin(): array {
        return $this->moderacionRepo->obtenerUsuariosAdmin();
    }

    public function actualizarUsuarioAdmin(int $idUsuario, array $datos, ?int $idActor = null): bool {
        return $this->moderacionRepo->actualizarUsuarioAdmin($idUsuario, $datos, $idActor);
    }

    public function cambiarRolUsuario(int $idUsuario, int $idRol, ?int $idActor = null): bool {
        return $this->moderacionRepo->cambiarRolUsuario($idUsuario, $idRol, $idActor);
    }

    public function cambiarEstadoUsuario(int $idUsuario, string $accion, ?int $idActor = null): bool {
        return $this->moderacionRepo->cambiarEstadoUsuario($idUsuario, $accion, $idActor);
    }

    public function resetearClaveUsuario(int $idUsuario, string $nuevaClave, ?int $idActor = null): bool {
        return $this->moderacionRepo->resetearClaveUsuario($idUsuario, $nuevaClave, $idActor);
    }

    public function recuperarClavePorEmail(string $email, string $fNac, string $nuevaClave): bool {
        return $this->moderacionRepo->recuperarClavePorEmail($email, $fNac, $nuevaClave);
    }

    public function obtenerLogsAuditoria(): array {
        return $this->auditoriaRepo->obtenerLogsAuditoria();
    }

    public function recomponerDesdeAuditoria(int $idLog, ?int $idActor = null): array {
        return $this->auditoriaRepo->recomponerDesdeAuditoria($idLog, $idActor);
    }

    public function generarBackupSql(?int $idActor = null, string $tier = 'manual', bool $guardarEnServidor = true): array {
        return $this->backupRepo->generarBackupSql($idActor, $tier, $guardarEnServidor);
    }

    public function restaurarBackupSql(string $sqlContenido, ?string $sha256Esperado = null, ?string $nombreArchivo = null, ?int $idActor = null): array {
        return $this->backupRepo->restaurarBackupSql($sqlContenido, $sha256Esperado, $nombreArchivo, $idActor);
    }

    public function listarCatalogoBackups(): array {
        return $this->backupRepo->listarCatalogoBackups();
    }

    public function obtenerBackupCatalogo(string $tier, string $nombreArchivo): array {
        return $this->backupRepo->obtenerBackupCatalogo($tier, $nombreArchivo);
    }

    public function restaurarDesdeCatalogo(string $tier, string $nombreArchivo, ?int $idActor = null): array {
        return $this->backupRepo->restaurarDesdeCatalogo($tier, $nombreArchivo, $idActor);
    }

    public function eliminarBackupCatalogo(string $tier, string $nombreArchivo, ?int $idActor = null): array {
        return $this->backupRepo->eliminarBackupCatalogo($tier, $nombreArchivo, $idActor);
    }
}
