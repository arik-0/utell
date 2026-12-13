<?php

/**
 * Entidad de Dominio Institucional: Universidad.
 */
class Universidad {
    private string $nombre;
    private string $estado;

    public function __construct(string $nombre, string $estado = 'activo') {
        $this->nombre = $nombre;
        $this->estado = $estado;
    }

    public function getNombre(): string { return $this->nombre; }
    public function getEstado(): string { return $this->estado; }
    public function estaActiva(): bool { return $this->estado === 'activo'; }
}
