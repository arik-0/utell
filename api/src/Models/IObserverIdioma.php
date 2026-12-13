<?php

/**
 * Patrón GoF Observer — Interfaz Observador de Idioma (T05).
 */
interface IObserverIdioma {
    /**
     * Notificado dinámicamente cuando cambia el idioma activo del sistema.
     * @param string $codigoIdioma
     * @param array<string,string> $leyendas
     */
    public function actualizarIdioma(string $codigoIdioma, array $leyendas): void;
}
