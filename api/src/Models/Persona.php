<?php

/**
 * Entidad abstracta de dominio civil: Persona.
 * Mantiene únicamente datos civiles y ciudad de residencia, sin colecciones inversas
 * para evitar acoplamiento en telaraña con los agregados de negocio.
 */
abstract class Persona {
    protected string $nombre;
    protected string $apellido;
    protected string $fechaNacimiento;
    protected ?string $celular;
    protected ?Ciudad $ciudad = null;

    public function __construct(
        string $nombre,
        string $apellido,
        string $fechaNacimiento,
        ?string $celular = null,
        ?Ciudad $ciudad = null
    ) {
        $this->nombre          = $nombre;
        $this->apellido        = $apellido;
        $this->fechaNacimiento = $fechaNacimiento;
        $this->celular         = $celular;
        $this->ciudad          = $ciudad;
    }

    public function getNombre(): string { return $this->nombre; }
    public function getApellido(): string { return $this->apellido; }
    public function getNombreCompleto(): string { return $this->nombre . ' ' . $this->apellido; }
    public function getFechaNacimiento(): string { return $this->fechaNacimiento; }
    public function getCelular(): ?string { return $this->celular; }
    public function getCiudad(): ?Ciudad { return $this->ciudad; }

    public function getEdad(): int {
        $nacimiento = new DateTime($this->fechaNacimiento);
        return $nacimiento->diff(new DateTime())->y;
    }

    public function setNombre(string $nombre): void { $this->nombre = $nombre; }
    public function setApellido(string $apellido): void { $this->apellido = $apellido; }
    public function setFechaNacimiento(string $fechaNacimiento): void { $this->fechaNacimiento = $fechaNacimiento; }
    public function setCelular(?string $celular): void { $this->celular = $celular; }
    public function setCiudad(?Ciudad $ciudad): void { $this->ciudad = $ciudad; }
}
