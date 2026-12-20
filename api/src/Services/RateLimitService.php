<?php
/**
 * Limitador de tasa liviano basado en archivos locales con LOCK_EX (sin dependencias externas).
 */
class RateLimitService {
    private static ?RateLimitService $instance = null;
    private string $storageDir;

    private function __construct() {
        $this->storageDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'utell_rl';
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0700, true);
        }
    }

    private function __clone() {}

    public static function getInstance(): RateLimitService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Registra un intento dentro de la ventana deslizante y determina si se permite.
     *
     * @return array{permitido: bool, reintentarEn: int, restantes: int}
     */
    public function consumir(string $bucket, string $clave, int $maxIntentos, int $ventanaSegundos): array {
        $ahora = time();
        $hash  = hash('sha256', $bucket . '|' . $clave);
        $ruta  = $this->storageDir . DIRECTORY_SEPARATOR . $hash . '.json';

        $fp = @fopen($ruta, 'c+');
        if (!$fp) {
            // Si el directorio temporal no permite escritura, no bloquea el flujo legítimo
            return ['permitido' => true, 'reintentarEn' => 0, 'restantes' => $maxIntentos];
        }

        $permitido    = true;
        $reintentarEn = 0;
        $restantes    = $maxIntentos;

        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $eventos = [];
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $desde = $ahora - $ventanaSegundos;
                    foreach ($decoded as $ts) {
                        $tsInt = (int)$ts;
                        if ($tsInt > $desde) {
                            $eventos[] = $tsInt;
                        }
                    }
                }
            }

            if (count($eventos) >= $maxIntentos) {
                $permitido    = false;
                $masViejo     = (int)min($eventos);
                $reintentarEn = max(1, ($masViejo + $ventanaSegundos) - $ahora);
                $restantes    = 0;
            } else {
                $eventos[] = $ahora;
                $restantes = max(0, $maxIntentos - count($eventos));
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($eventos));
            fflush($fp);
            flock($fp, LOCK_UN);
        }

        fclose($fp);

        return [
            'permitido'    => $permitido,
            'reintentarEn' => $reintentarEn,
            'restantes'    => $restantes,
        ];
    }
}
