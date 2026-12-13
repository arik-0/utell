<?php

/**
 * A03 — Servicio de Serialización de Excepciones y Entidades (Patrón Singleton).
 * Genera archivos serializados estructurados en formato JSON o XML (DOMDocument).
 */
class SerializacionService {
    private static ?SerializacionService $instance = null;
    private string $storageDir;

    private function __construct(?string $storageDir = null) {
        $this->storageDir = $storageDir ?? (__DIR__ . '/../../storage/serializados');
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0755, true);
        }
    }

    private function __clone() {}

    public static function getInstance(): SerializacionService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getStorageDir(): string {
        return $this->storageDir;
    }

    public function serializarExcepcion(Throwable $ex, array $contexto = [], string $formato = 'json'): array {
        $payload = [
            'tipo'      => 'ExcepcionSistema',
            'clase'     => get_class($ex),
            'codigo'    => $ex->getCode(),
            'mensaje'   => $ex->getMessage(),
            'archivo'   => basename($ex->getFile()),
            'linea'     => $ex->getLine(),
            'timestamp' => date('c'),
            'contexto'  => $contexto,
        ];
        return $this->escribirArchivo('excepcion', $payload, $formato);
    }

    public function serializarEntidad(string $tipoEntidad, array $datos, string $formato = 'json'): array {
        $payload = [
            'tipo'      => preg_replace('/[^a-zA-Z0-9_\-]/', '_', $tipoEntidad) ?: 'Entidad',
            'timestamp' => date('c'),
            'datos'     => $datos,
        ];
        return $this->escribirArchivo(strtolower($payload['tipo']), $payload, $formato);
    }

    public function listarArchivos(): array {
        if (!is_dir($this->storageDir)) {
            return [];
        }
        $archivos = [];
        foreach (scandir($this->storageDir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || $name === '.gitkeep') {
                continue;
            }
            $full = $this->storageDir . DIRECTORY_SEPARATOR . $name;
            if (is_file($full)) {
                $archivos[] = [
                    'nombre'        => $name,
                    'tamanoBytes'   => filesize($full),
                    'fecha'         => date('Y-m-d H:i:s', (int)filemtime($full)),
                    'formato'       => strtolower(pathinfo($name, PATHINFO_EXTENSION)),
                ];
            }
        }
        usort($archivos, static fn($a, $b) => strcmp($b['nombre'], $a['nombre']));
        return $archivos;
    }

    private function escribirArchivo(string $prefijo, array $payload, string $formato): array {
        $fmt = strtolower(trim($formato)) === 'xml' ? 'xml' : 'json';
        $nombre = sprintf('%s_%s_%s.%s', $prefijo, date('Ymd_His'), bin2hex(random_bytes(3)), $fmt);
        $ruta   = $this->storageDir . DIRECTORY_SEPARATOR . $nombre;

        if ($fmt === 'xml') {
            $doc = new DOMDocument('1.0', 'UTF-8');
            $doc->formatOutput = true;
            $root = $doc->createElement('registroSerializado');
            $doc->appendChild($root);
            $this->arrayAXml($doc, $root, $payload);
            $contenido = $doc->saveXML() ?: '';
        } else {
            $contenido = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        }

        if (@file_put_contents($ruta, $contenido) === false) {
            throw new RuntimeException("No se pudo escribir el archivo serializado en {$ruta}");
        }

        return [
            'archivo'     => $nombre,
            'ruta'        => $ruta,
            'formato'     => $fmt,
            'tamanoBytes' => strlen($contenido),
            'contenido'   => $contenido,
        ];
    }

    private function arrayAXml(DOMDocument $doc, DOMElement $parent, array $data): void {
        foreach ($data as $key => $val) {
            $tag = is_numeric($key) ? 'item' : (preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$key) ?: 'campo');
            $node = $doc->createElement($tag);
            if (is_array($val)) {
                $this->arrayAXml($doc, $node, $val);
            } else {
                $text = $val === null ? '' : (is_bool($val) ? ($val ? 'true' : 'false') : (string)$val);
                $node->appendChild($doc->createTextNode($text));
            }
            $parent->appendChild($node);
        }
    }
}
