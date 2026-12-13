<?php
require_once __DIR__ . '/ComponenteSeguridad.php';

/**
 * Patrón GoF Composite — Hoja (Leaf): Permiso atómico del sistema RBAC.
 */
class Permiso extends ComponenteSeguridad {
    private ?int $idPermiso;
    private string $codigoAccion;

    public function __construct(string $nombre, string $codigoAccion, ?int $idPermiso = null) {
        parent::__construct($nombre);
        $this->codigoAccion = strtoupper(trim($codigoAccion));
        $this->idPermiso    = $idPermiso;
    }

    public function getIdPermiso(): ?int { return $this->idPermiso; }
    public function getCodigoAccion(): string { return $this->codigoAccion; }

    public function tienePermiso(string $codigoAccion): bool {
        return $this->codigoAccion === $codigoAccion
            || in_array($this->codigoAccion, ['OWNER_FULL', 'ADMIN_FULL'], true);
    }

    /** @return string[] */
    public function obtenerCodigosPermiso(): array {
        return [$this->codigoAccion];
    }
}
