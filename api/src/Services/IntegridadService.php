<?php
require_once __DIR__ . '/../Repositories/IntegridadRepository.php';
require_once __DIR__ . '/../Repositories/AuditoriaRepository.php';

/**
 * T08 — Servicio de Gestión de Dígitos Verificadores (DVH y DVV) — Patrón Singleton.
 * El algoritmo pondera contenido, posición de carácter y posición del atributo en la entidad
 * para detectar tanto inserciones/borrados externos como permutaciones de datos.
 */
class IntegridadService {
    private static ?IntegridadService $instance = null;
    private ?IntegridadRepository $repo = null;

    private function __construct() {}
    private function __clone() {}

    public static function getInstance(): IntegridadService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function getRepo(): IntegridadRepository {
        if ($this->repo === null) {
            $this->repo = new IntegridadRepository();
        }
        return $this->repo;
    }

    /**
     * Calcula el Dígito Verificador Horizontal (DVH) considerando:
     * - Índice posicional del atributo ($idxAttr + 1)
     * - Posición de cada byte/carácter ($posChar + 1)
     * - Valor ASCII/byte del carácter
     */
    public function calcularDvhFila(array $fila, array $campos): string {
        $sumaPonderada = 0;
        $partesCanon   = [];

        foreach (array_values($campos) as $idxAttr => $campo) {
            $pesoAttr = $idxAttr + 1;
            $valor    = (string)($fila[$campo] ?? '');
            $len      = strlen($valor);

            $acumAttr = 0;
            for ($i = 0; $i < $len; $i++) {
                $acumAttr += ord($valor[$i]) * ($i + 1);
            }
            $sumaPonderada += $pesoAttr * ($acumAttr + $len + 7);
            $partesCanon[]  = "{$pesoAttr}:{$campo}=" . base64_encode($valor);
        }

        return hash('sha256', $sumaPonderada . '|' . implode('|', $partesCanon));
    }

    /**
     * Calcula el Dígito Verificador Vertical (DVV) sobre los DVH ordenados de una tabla.
     * @param string[] $dvhsOrdenados
     */
    public function calcularDvvTabla(array $dvhsOrdenados): string {
        $canon = [];
        foreach (array_values($dvhsOrdenados) as $idxFila => $dvh) {
            $canon[] = ($idxFila + 1) . ':' . $dvh;
        }
        return hash('sha256', count($dvhsOrdenados) . '|' . implode('|', $canon));
    }

    public function recalcularTabla(string $tabla): array {
        $cfg = IntegridadRepository::TABLAS_CRITICAS[$tabla] ?? null;
        if (!$cfg) {
            throw new InvalidArgumentException("Tabla no soportada: {$tabla}");
        }
        $repo   = $this->getRepo();
        $filas  = $repo->obtenerFilasCriticas($tabla);
        $pk     = $cfg['pk'];
        $campos = $cfg['campos'];
        $dvhs   = [];

        foreach ($filas as $fila) {
            $dvh = $this->calcularDvhFila($fila, $campos);
            $repo->actualizarDvhFila($tabla, (int)$fila[$pk], $dvh);
            $dvhs[] = $dvh;
        }

        $dvv = $this->calcularDvvTabla($dvhs);
        $repo->guardarDvv($tabla, $dvv, count($filas));

        return [
            'tabla'          => $tabla,
            'totalRegistros' => count($filas),
            'dvv'            => $dvv,
        ];
    }

    public function recalcularTodo(?int $idActor = null): array {
        $resumen = [];
        foreach (array_keys(IntegridadRepository::TABLAS_CRITICAS) as $tabla) {
            $resumen[$tabla] = $this->recalcularTabla($tabla);
        }

        (new AuditoriaRepository())->registrar(
            $idActor,
            'RECALCULAR_INTEGRIDAD_DV',
            'Recálculo completo de Dígitos Verificadores (DVH/DVV) en tablas críticas',
            'digitos_verificadores_verticales',
            null,
            null,
            json_encode($resumen, JSON_UNESCAPED_UNICODE)
        );

        return [
            'success' => true,
            'tablas'  => $resumen,
        ];
    }

    public function sincronizarTablaSiInicializada(string $tabla): void {
        try {
            $repo = $this->getRepo();
            if ($repo->obtenerDvvAlmacenado($tabla) !== null) {
                $this->recalcularTabla($tabla);
            }
        } catch (Throwable $e) {
            error_log("IntegridadService::sincronizarTablaSiInicializada({$tabla}): " . $e->getMessage());
        }
    }

    public function verificarIntegridadGlobal(): array {
        $repo    = $this->getRepo();
        $errores = [];
        $tablas  = [];

        foreach (IntegridadRepository::TABLAS_CRITICAS as $tabla => $cfg) {
            $filas    = $repo->obtenerFilasCriticas($tabla);
            $pk       = $cfg['pk'];
            $campos   = $cfg['campos'];
            $dvhsCalc = [];
            $fallasH  = [];

            foreach ($filas as $fila) {
                $esperado = $this->calcularDvhFila($fila, $campos);
                $actual   = (string)($fila['dvh'] ?? '');
                $dvhsCalc[] = $esperado;

                if ($actual !== '' && !hash_equals($esperado, $actual)) {
                    $fallasH[] = (int)$fila[$pk];
                }
            }

            $dvvCalc       = $this->calcularDvvTabla($dvhsCalc);
            $dvvAlmacenado = $repo->obtenerDvvAlmacenado($tabla);
            $fallaV        = false;

            if ($dvvAlmacenado !== null && !hash_equals((string)$dvvAlmacenado['dvv'], $dvvCalc)) {
                $fallaV = true;
            }

            if (!empty($fallasH)) {
                $errores[] = "DVH inconsistente en '{$tabla}' para ID(s): " . implode(', ', $fallasH);
            }
            if ($fallaV) {
                $errores[] = "DVV vertical inconsistente en '{$tabla}' (posible alta/baja/alteración externa).";
            }

            $tablas[$tabla] = [
                'totalRegistros' => count($filas),
                'dvvInicializado'=> $dvvAlmacenado !== null,
                'fallasDvh'      => $fallasH,
                'fallaDvv'       => $fallaV,
                'integro'        => empty($fallasH) && !$fallaV,
            ];
        }

        return [
            'integro' => empty($errores),
            'errores' => $errores,
            'tablas'  => $tablas,
        ];
    }
}
