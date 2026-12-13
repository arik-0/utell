<?php

/**
 * Entidad de Dominio Académico: Carrera.
 */
class Carrera {
    private string $nombre;

    public function __construct(string $nombre) {
        $this->nombre = $nombre;
    }

    public function getNombre(): string { return $this->nombre; }
}
