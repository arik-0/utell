<?php
require_once __DIR__ . '/../Models/IObserverIdioma.php';
require_once __DIR__ . '/../Repositories/IdiomaRepository.php';

/**
 * T05 — Gestión de Múltiples Idiomas (Subject del Patrón GoF Observer + Singleton).
 * Mantiene los observadores suscriptos y notifica dinámicamente ante cambios de idioma.
 */
class IdiomaService {
    private static ?IdiomaService $instance = null;
    private string $idiomaActual = 'es';
    /** @var array<string,string> */
    private array $leyendasActuales = [];
    /** @var IObserverIdioma[] */
    private array $observadores = [];
    private ?IdiomaRepository $repo = null;

    private function __construct() {}
    private function __clone() {}

    public static function getInstance(): IdiomaService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function getRepo(): IdiomaRepository {
        if ($this->repo === null) {
            $this->repo = new IdiomaRepository();
        }
        return $this->repo;
    }

    public function adjuntar(IObserverIdioma $observer): void {
        foreach ($this->observadores as $obs) {
            if ($obs === $observer) {
                return;
            }
        }
        $this->observadores[] = $observer;
    }

    public function desadjuntar(IObserverIdioma $observer): void {
        $this->observadores = array_values(array_filter(
            $this->observadores,
            static fn(IObserverIdioma $obs) => $obs !== $observer
        ));
    }

    public function notificar(): void {
        foreach ($this->observadores as $obs) {
            $obs->actualizarIdioma($this->idiomaActual, $this->leyendasActuales);
        }
    }

    /**
     * Cambia el idioma activo, actualiza leyendas dinámicas y notifica a todos los observadores.
     * @param array<string,string>|null $leyendasOverride Permite pruebas unitarias sin conexión SQL
     */
    public function cambiarIdioma(string $codigo, ?array $leyendasOverride = null): array {
        $codigoNorm = strtolower(trim($codigo)) ?: 'es';
        $leyendas = $leyendasOverride !== null
            ? $leyendasOverride
            : $this->getRepo()->obtenerLeyendas($codigoNorm);

        $this->idiomaActual     = $codigoNorm;
        $this->leyendasActuales = $leyendas;
        $this->notificar();

        return [
            'codigo'   => $this->idiomaActual,
            'leyendas' => $this->leyendasActuales,
        ];
    }

    public function getIdiomaActual(): string {
        return $this->idiomaActual;
    }

    /** @return array<string,string> */
    public function getLeyendasActuales(): array {
        return $this->leyendasActuales;
    }

    public function obtenerIdiomas(): array {
        return $this->getRepo()->obtenerIdiomas();
    }

    /** @return array<string,string> */
    public function obtenerLeyendas(string $codigo): array {
        return $this->getRepo()->obtenerLeyendas($codigo);
    }

    public function crearIdioma(string $codigo, string $nombre): int {
        return $this->getRepo()->crearIdioma($codigo, $nombre);
    }

    public function guardarLeyenda(string $codigoIdioma, string $clave, string $texto): bool {
        return $this->getRepo()->guardarLeyenda($codigoIdioma, $clave, $texto);
    }
}
