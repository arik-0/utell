<?php

/**
 * Entidad de Dominio: Mensaje (mensajería directa con visibilidad unilateral).
 */
class Mensaje {
    private ?int $idMensaje;
    private int $idEmisor;
    private int $idReceptor;
    private string $contenidoTexto;
    private string $fechaMensaje;
    private string $horaMensaje;
    private ?string $fechaEntrega = null;
    private ?string $fechaLectura = null;
    private string $estadoLectura; // 'Enviado' | 'Entregado' | 'Leido'
    private bool $leido;
    private bool $ocultoEmisor;
    private bool $ocultoReceptor;

    public function __construct(
        int $idEmisor,
        int $idReceptor,
        string $contenidoTexto,
        ?string $fechaMensaje = null,
        ?string $horaMensaje = null,
        bool $leido = false,
        ?int $idMensaje = null,
        bool $ocultoEmisor = false,
        bool $ocultoReceptor = false
    ) {
        $this->idMensaje      = $idMensaje;
        $this->idEmisor       = $idEmisor;
        $this->idReceptor     = $idReceptor;
        $this->contenidoTexto = trim($contenidoTexto);
        $this->fechaMensaje   = $fechaMensaje ?? date('Y-m-d');
        $this->horaMensaje    = $horaMensaje ?? date('H:i:s');
        $this->leido          = $leido;
        $this->estadoLectura  = $leido ? 'Leido' : 'Enviado';
        $this->ocultoEmisor   = $ocultoEmisor;
        $this->ocultoReceptor = $ocultoReceptor;
    }

    public function getIdMensaje(): ?int { return $this->idMensaje; }
    public function getIdEmisor(): int { return $this->idEmisor; }
    public function getIdReceptor(): int { return $this->idReceptor; }
    public function getContenidoTexto(): string { return $this->contenidoTexto; }
    public function getFechaMensaje(): string { return $this->fechaMensaje; }
    public function getHoraMensaje(): string { return $this->horaMensaje; }
    public function getFechaEntrega(): ?string { return $this->fechaEntrega; }
    public function getFechaLectura(): ?string { return $this->fechaLectura; }
    public function isLeido(): bool { return $this->leido; }
    public function getEstadoLectura(): string { return $this->estadoLectura; }
    public function isOcultoEmisor(): bool { return $this->ocultoEmisor; }
    public function isOcultoReceptor(): bool { return $this->ocultoReceptor; }

    public function ocultarParaUsuario(int $idUsuario): void {
        if ($idUsuario === $this->idEmisor) {
            $this->ocultoEmisor = true;
        } elseif ($idUsuario === $this->idReceptor) {
            $this->ocultoReceptor = true;
        }
    }

    public function esVisiblePara(int $idUsuario): bool {
        if ($idUsuario === $this->idEmisor) {
            return !$this->ocultoEmisor;
        }
        if ($idUsuario === $this->idReceptor) {
            return !$this->ocultoReceptor;
        }
        return false;
    }

    public function marcarEntregado(): void {
        if (!$this->leido) {
            $this->estadoLectura = 'Entregado';
            $this->fechaEntrega  = date('Y-m-d H:i:s');
        }
    }

    public function marcarLeido(): void {
        $this->leido         = true;
        $this->estadoLectura = 'Leido';
        $this->fechaLectura  = date('Y-m-d H:i:s');
    }

    public function toArray(): array {
        return [
            'idMensajeDirecto' => $this->idMensaje,
            'idEmisor'         => $this->idEmisor,
            'idReceptor'       => $this->idReceptor,
            'fechaMensaje'     => $this->fechaMensaje,
            'horaMensaje'      => $this->horaMensaje,
            'textoMensaje'     => $this->contenidoTexto,
            'leido'            => $this->leido ? 1 : 0,
            'fechaLectura'     => $this->fechaLectura,
            'estadoLectura'    => $this->estadoLectura,
            'ocultoEmisor'     => $this->ocultoEmisor ? 1 : 0,
            'ocultoReceptor'   => $this->ocultoReceptor ? 1 : 0,
        ];
    }
}
