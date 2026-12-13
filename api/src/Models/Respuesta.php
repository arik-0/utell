<?php
require_once __DIR__ . '/Usuario.php';
require_once __DIR__ . '/Publicacion.php';

/**
 * Entidad de Dominio: Respuesta (hilo académico asociado a Publicacion).
 */
class Respuesta {
    private string $texto;
    private string $fecha;
    private string $hora;
    private Usuario $autor;
    private Publicacion $publicacion;

    public function __construct(
        Usuario $autor,
        Publicacion $publicacion,
        string $texto,
        ?string $fecha = null,
        ?string $hora = null
    ) {
        $this->autor       = $autor;
        $this->publicacion = $publicacion;
        $this->texto       = $texto;
        $this->fecha       = $fecha ?? date('Y-m-d');
        $this->hora        = $hora ?? date('H:i:s');
    }

    public function validarTexto(): bool { return trim($this->texto) !== ''; }
    public function getTexto(): string { return $this->texto; }
    public function getFecha(): string { return $this->fecha; }
    public function getHora(): string { return $this->hora; }
    public function getAutor(): Usuario { return $this->autor; }
    public function getPublicacion(): Publicacion { return $this->publicacion; }
}
