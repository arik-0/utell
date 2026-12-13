<?php

/**
 * Entidad de Dominio Geográfico: Ciudad.
 */
class Ciudad {
    private string $nombre;

    public function __construct(string $nombre) {
        $this->nombre = $nombre;
    }

    public function getNombre(): string { return $this->nombre; }
}
