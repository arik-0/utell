<?php
require_once __DIR__ . '/Usuario.php';
require_once __DIR__ . '/OfertaAcademica.php';

/**
 * Entidad Intermedia: InscripcionAcademica (vincula Usuario con una OfertaAcademica).
 */
class InscripcionAcademica {
    private int $anioIngreso;
    private string $estadoCursado;
    private Usuario $usuario;
    private OfertaAcademica $ofertaAcademica;

    public function __construct(
        Usuario $usuario,
        OfertaAcademica $ofertaAcademica,
        ?int $anioIngreso = null,
        string $estadoCursado = 'activo'
    ) {
        $this->usuario         = $usuario;
        $this->ofertaAcademica = $ofertaAcademica;
        $this->anioIngreso     = $anioIngreso ?? (int)date('Y');
        $this->estadoCursado   = $estadoCursado;
    }

    public function getAnioIngreso(): int { return $this->anioIngreso; }
    public function getEstadoCursado(): string { return $this->estadoCursado; }
    public function getUsuario(): Usuario { return $this->usuario; }
    public function getOfertaAcademica(): OfertaAcademica { return $this->ofertaAcademica; }

    public function validarCursado(): bool {
        return $this->estadoCursado === 'activo';
    }
}
