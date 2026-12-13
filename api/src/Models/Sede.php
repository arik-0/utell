<?php
require_once __DIR__ . '/Ciudad.php';
require_once __DIR__ . '/Universidad.php';

/**
 * Entidad de Dominio Institucional: Sede.
 */
class Sede {
    private string $nombre;
    private ?string $telefono;
    private ?Universidad $universidad;
    private Ciudad $ciudad;

    public function __construct(string $nombre, ?string $telefono, Ciudad $ciudad, ?Universidad $universidad = null) {
        $this->nombre      = $nombre;
        $this->telefono    = $telefono;
        $this->ciudad      = $ciudad;
        $this->universidad = $universidad;
    }

    public function getNombre(): string { return $this->nombre; }
    public function getTelefono(): ?string { return $this->telefono; }
    public function getCiudad(): Ciudad { return $this->ciudad; }
    public function getUniversidad(): ?Universidad { return $this->universidad; }
    public function setUniversidad(?Universidad $universidad): void { $this->universidad = $universidad; }
}
