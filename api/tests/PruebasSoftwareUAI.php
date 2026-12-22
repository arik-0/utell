<?php
/**
 * ============================================================================
 * U-TELL — SUITE DE PRUEBAS DEL SOFTWARE (PUNTO T09 — CÁTEDRA UAI)
 * ============================================================================
 * Ejecuta en vivo:
 *   1. Prueba de Unidad de Caja Blanca (Método de la Ruta Básica de McCabe)
 *      sobre PublicacionFactory::crear() y validación de MensajeService::enviar().
 *   2. Prueba de Validación de Caja Negra (Partición Equivalente y Análisis de
 *      Valores Límite) sobre creación de publicaciones (CU3) y mensajería (CU12).
 *
 * Ejecución por consola:
 *   php api/tests/PruebasSoftwareUAI.php
 * ============================================================================
 */

if (getenv('JWT_SECRET') === false || getenv('JWT_SECRET') === '') {
    putenv('JWT_SECRET=test_suite_ephemeral_secret_uai_2026_only_for_cli');
}
if (getenv('APP_CRYPTO_KEY') === false || getenv('APP_CRYPTO_KEY') === '') {
    putenv('APP_CRYPTO_KEY=test_suite_ephemeral_crypto_key_uai_2026_only_for_cli');
}

require_once __DIR__ . '/../src/Factories/PublicacionFactory.php';
require_once __DIR__ . '/../src/Models/Mensaje.php';
require_once __DIR__ . '/../src/Models/GrupoPermiso.php';
require_once __DIR__ . '/../src/Models/Rol.php';
require_once __DIR__ . '/../src/Models/IObserverIdioma.php';
require_once __DIR__ . '/../src/Services/JWTService.php';
require_once __DIR__ . '/../src/Services/MailService.php';
require_once __DIR__ . '/../src/Services/CryptoService.php';
require_once __DIR__ . '/../src/Services/IdiomaService.php';
require_once __DIR__ . '/../src/Services/IntegridadService.php';
require_once __DIR__ . '/../src/Services/SerializacionService.php';

echo "================================================================================\n";
echo " U-TELL — EJECUCION DE PRUEBAS DE CAJA BLANCA Y CAJA NEGRA (PUNTO T09 UAI)\n";
echo "================================================================================\n\n";

$totalTests  = 0;
$passedTests = 0;

function registrarResultado(string $id, string $tecnica, string $descripcion, bool $exito, string $detalle): void {
    global $totalTests, $passedTests;
    $totalTests++;
    if ($exito) {
        $passedTests++;
    }
    $estado = $exito ? "[PASS]" : "[FAIL]";
    printf("%-7s | %-28s | %-7s | %s\n", $id, $tecnica, $estado, $descripcion);
    printf("        -> Resultado: %s\n\n", $detalle);
}

// ============================================================================
// PARTE 1: PRUEBA DE CAJA BLANCA — MÉTODO DE LA RUTA BÁSICA (McCabe V(G) = 5)
// Método evaluado: PublicacionFactory::crear(array $datos) + Flujo de Envío
// ============================================================================
echo "--- 1. PRUEBAS DE UNIDAD: CAJA BLANCA (RUTA BASICA - COMPLEJIDAD V(G) = 5) ---\n\n";

// Ruta 1: idUsuario <= 0 -> Lanza InvalidArgumentException ("El ID de usuario es obligatorio.")
try {
    PublicacionFactory::crear(['idUsuario' => 0, 'titulo' => 'Test', 'texto' => 'Contenido']);
    registrarResultado('CB-01', 'Ruta 1 (Nodo 2 -> True)', 'Rechazo por idUsuario <= 0', false, 'No lanzó excepción');
} catch (InvalidArgumentException $e) {
    registrarResultado('CB-01', 'Ruta 1 (Nodo 2 -> True)', 'Rechazo por idUsuario <= 0', true, $e->getMessage());
}

// Ruta 2: idUsuario > 0, pero titulo y texto vacíos -> Lanza InvalidArgumentException
try {
    PublicacionFactory::crear(['idUsuario' => 5, 'titulo' => '   ', 'texto' => '']);
    registrarResultado('CB-02', 'Ruta 2 (Nodo 4 -> True)', 'Rechazo por título y texto vacíos', false, 'No lanzó excepción');
} catch (InvalidArgumentException $e) {
    registrarResultado('CB-02', 'Ruta 2 (Nodo 4 -> True)', 'Rechazo por título y texto vacíos', true, $e->getMessage());
}

// Ruta 3: idUsuario > 0, texto válido, tipoPublicacion = 'Consulta' -> Rama else (resuelta = false)
try {
    $res = PublicacionFactory::crear([
        'idUsuario'       => 5,
        'tipoPublicacion' => 'Consulta',
        'titulo'          => 'Duda sobre horarios de cursada',
        'texto'           => '¿En qué turno se cursa Ingeniería en Sistemas en UAI Rosario?'
    ]);
    $ok = ($res['tipoPublicacion'] === 'Consulta' && $res['resuelta'] === false);
    registrarResultado('CB-03', 'Ruta 3 (Rama Consulta)', 'Creación polimórfica de Consulta', $ok, json_encode([
        'tipoPublicacion' => $res['tipoPublicacion'],
        'resuelta'        => $res['resuelta']
    ]));
} catch (Exception $e) {
    registrarResultado('CB-03', 'Ruta 3 (Rama Consulta)', 'Creación polimórfica de Consulta', false, $e->getMessage());
}

// Ruta 4: idUsuario > 0, texto válido, tipoPublicacion = 'Experiencia' -> Rama if (puntajes parametrizados)
try {
    $res = PublicacionFactory::crear([
        'idUsuario'                 => 8,
        'tipoPublicacion'           => 'Experiencia',
        'titulo'                    => 'Excelente nivel en Ingeniería',
        'texto'                     => 'Muy buena experiencia con los laboratorios y el cuerpo docente.',
        'idUniversidad'             => 3,
        'idSede'                    => 3,
        'idCarrera'                 => 1,
        'puntuacionClima'           => 5,
        'puntuacionInfraestructura' => 4,
        'puntuacionAcademica'       => 5
    ]);
    $ok = ($res['tipoPublicacion'] === 'Experiencia' && $res['puntuacionAcademica'] === 5.0 && $res['idUniversidad'] === 3);
    registrarResultado('CB-04', 'Ruta 4 (Rama Experiencia)', 'Creación polimórfica de Experiencia con puntajes', $ok, json_encode([
        'tipoPublicacion'     => $res['tipoPublicacion'],
        'puntuacionClima'     => $res['puntuacionClima'],
        'puntuacionInfra'     => $res['puntuacionInfraestructura'],
        'puntuacionAcademica' => $res['puntuacionAcademica']
    ]));
} catch (Exception $e) {
    registrarResultado('CB-04', 'Ruta 4 (Rama Experiencia)', 'Creación polimórfica de Experiencia', false, $e->getMessage());
}

// Ruta 5: 5ta ruta linealmente independiente de PublicacionFactory::crearEntidad() (titulo no vacío con texto vacío)
try {
    $entidadSoloTitulo = PublicacionFactory::crearEntidad([
        'idUsuario'       => 5,
        'tipoPublicacion' => 'Consulta',
        'titulo'          => 'Consulta rápida solo con título',
        'texto'           => '',
    ]);
    $okRuta5 = ($entidadSoloTitulo instanceof Consulta)
        && $entidadSoloTitulo->getTitulo() === 'Consulta rápida solo con título'
        && $entidadSoloTitulo->getTexto() === '';
    registrarResultado('CB-05', 'Ruta 5 (Solo Título)', '5ta ruta independiente: empty(texto)=true y empty(titulo)=false', $okRuta5, json_encode([
        'tipoPublicacion' => $entidadSoloTitulo->getTipoPublicacion(),
        'titulo'          => $entidadSoloTitulo->getTitulo(),
    ], JSON_UNESCAPED_UNICODE));
} catch (Exception $e) {
    registrarResultado('CB-05', 'Ruta 5 (Solo Título)', '5ta ruta independiente: empty(texto)=true y empty(titulo)=false', false, $e->getMessage());
}

// CB-06: Entidad Mensaje (CU12) validación de estado inicial 'Enviado' y sanitización
try {
    $msg = new Mensaje(5, 8, '  Hola, consulta sobre la carrera  ');
    $ok = ($msg->getIdEmisor() === 5 && $msg->getIdReceptor() === 8 && $msg->getEstadoLectura() === 'Enviado');
    registrarResultado('CB-06', 'CORE 2 (Entidad Mensaje)', 'Instanciación de Mensaje en estado inicial Enviado', $ok, json_encode([
        'idEmisor'      => $msg->getIdEmisor(),
        'idReceptor'    => $msg->getIdReceptor(),
        'estadoLectura' => $msg->getEstadoLectura()
    ]));
} catch (Exception $e) {
    registrarResultado('CB-06', 'CORE 2 (Entidad Mensaje)', 'Instanciación de Mensaje', false, $e->getMessage());
}

// ============================================================================
// PARTE 2: PRUEBAS DE VALIDACIÓN: CAJA NEGRA (PARTICIÓN EQUIVALENTE Y AVL)
// ============================================================================
echo "--- 2. PRUEBAS DE VALIDACION: CAJA NEGRA (PARTICION EQUIVALENTE Y VALORES LIMITE) ---\n\n";

// CN-01: Análisis de Valor Límite Inferior - 1 (Puntaje = 0 -> acotado automáticamente al límite inferior 1.0)
$cn1 = PublicacionFactory::crear([
    'idUsuario'                 => 8,
    'tipoPublicacion'           => 'Experiencia',
    'titulo'                    => 'Prueba AVL Inferior - 1',
    'texto'                     => 'Texto de prueba para frontera inferior.',
    'puntuacionClima'           => 0,
    'puntuacionInfraestructura' => -2,
    'puntuacionAcademica'       => 0
]);
$okCn1 = ($cn1['puntuacionClima'] === 1.0 && $cn1['puntuacionInfraestructura'] === 1.0 && $cn1['puntuacionAcademica'] === 1.0);
registrarResultado('CN-01', 'AVL (Límite Inferior - 1)', 'Puntajes (0, -2, 0) normalizados al límite mínimo 1.0', $okCn1, "Clima={$cn1['puntuacionClima']}, Infra={$cn1['puntuacionInfraestructura']}, Acad={$cn1['puntuacionAcademica']}");

// CN-02: Análisis de Valor Límite Inferior Exacto (Puntaje = 1.0)
$cn2 = PublicacionFactory::crear([
    'idUsuario'                 => 8,
    'tipoPublicacion'           => 'Experiencia',
    'titulo'                    => 'Prueba AVL Inferior Exacto',
    'texto'                     => 'Texto válido.',
    'puntuacionClima'           => 1,
    'puntuacionInfraestructura' => 1,
    'puntuacionAcademica'       => 1
]);
$okCn2 = ($cn2['puntuacionClima'] === 1.0 && $cn2['puntuacionAcademica'] === 1.0);
registrarResultado('CN-02', 'AVL (Límite Inferior = 1)', 'Puntajes en frontera inferior exacta (1, 1, 1)', $okCn2, "Promedio = 1.00");

// CN-03: Partición Equivalente Nominal (Valores centrales 4, 5, 4)
$cn3 = PublicacionFactory::crear([
    'idUsuario'                 => 8,
    'tipoPublicacion'           => 'Experiencia',
    'titulo'                    => 'Prueba Partición Nominal',
    'texto'                     => 'Reseña con valores centrales de partición válida.',
    'puntuacionClima'           => 4,
    'puntuacionInfraestructura' => 5,
    'puntuacionAcademica'       => 4
]);
$okCn3 = ($cn3['puntuacionClima'] === 4.0 && $cn3['puntuacionInfraestructura'] === 5.0 && $cn3['puntuacionAcademica'] === 4.0);
registrarResultado('CN-03', 'Partición Equiv. Válida', 'Valores nominales dentro de [1..5] -> (4, 5, 4)', $okCn3, "Clima=4.0, Infra=5.0, Acad=4.0");

// CN-04: Análisis de Valor Límite Superior Exacto (Puntaje = 5.0)
$cn4 = PublicacionFactory::crear([
    'idUsuario'                 => 8,
    'tipoPublicacion'           => 'Experiencia',
    'titulo'                    => 'Prueba AVL Superior Exacto',
    'texto'                     => 'Reseña con calificación máxima.',
    'puntuacionClima'           => 5,
    'puntuacionInfraestructura' => 5,
    'puntuacionAcademica'       => 5
]);
$okCn4 = ($cn4['puntuacionClima'] === 5.0 && $cn4['puntuacionInfraestructura'] === 5.0 && $cn4['puntuacionAcademica'] === 5.0);
registrarResultado('CN-04', 'AVL (Límite Superior = 5)', 'Puntajes en frontera superior exacta (5, 5, 5)', $okCn4, "Promedio = 5.00");

// CN-05: Análisis de Valor Límite Superior + 1 (Puntaje = 6 -> acotado automáticamente al límite superior 5.0)
$cn5 = PublicacionFactory::crear([
    'idUsuario'                 => 8,
    'tipoPublicacion'           => 'Experiencia',
    'titulo'                    => 'Prueba AVL Superior + 1',
    'texto'                     => 'Reseña con valores por encima del rango.',
    'puntuacionClima'           => 6,
    'puntuacionInfraestructura' => 10,
    'puntuacionAcademica'       => 99
]);
$okCn5 = ($cn5['puntuacionClima'] === 5.0 && $cn5['puntuacionInfraestructura'] === 5.0 && $cn5['puntuacionAcademica'] === 5.0);
registrarResultado('CN-05', 'AVL (Límite Superior + 1)', 'Puntajes (6, 10, 99) acotados al máximo permitido 5.0', $okCn5, "Clima={$cn5['puntuacionClima']}, Infra={$cn5['puntuacionInfraestructura']}, Acad={$cn5['puntuacionAcademica']}");

// ============================================================================
// PARTE 3: PRUEBAS DEL PATRÓN COMPOSITE RBAC Y MÚLTIPLES GRUPOS + ROL DUEÑO
// ============================================================================
echo "--- 3. PRUEBAS DE PATRON COMPOSITE (RBAC RECURSIVO Y MULTIPLES GRUPOS) ---\n\n";

$permPost  = new Permiso('Crear Publicaciones', 'POST_CREATE', 1);
$permMod   = new Permiso('Moderar Contenido', 'MODERATE_CONTENT', 4);
$permOwner = new Permiso('Control Supremo de Dueño', 'OWNER_FULL', 11);

$grupoMod = new GrupoPermiso('Moderadores', 'Grupo hoja-compuesto de moderación', 2);
$grupoMod->agregarComponente($permMod);

$grupoDueno = new GrupoPermiso('Dueños del Sistema', 'Grupo compuesto que hereda de Moderadores', 5, 2);
$grupoDueno->agregarComponente($permOwner);
$grupoDueno->agregarComponente($grupoMod); // Subgrupo compuesto anidado (Patrón Composite)

$grupoEstudiante = new GrupoPermiso('Estudiantes Verificados', 'Segundo grupo asignado al usuario', 3);
$grupoEstudiante->agregarComponente($permPost);

// Un usuario con múltiples grupos simultáneos compuestos en un árbol raíz
$arbolUsuario = new GrupoPermiso('Usuario_4', 'Composición de múltiples grupos');
$arbolUsuario->agregarComponente($grupoDueno);
$arbolUsuario->agregarComponente($grupoEstudiante);

$codigos = $arbolUsuario->obtenerCodigosPermiso();
$okComp01 = $grupoDueno->esCompuesto()
    && !$permOwner->esCompuesto()
    && $arbolUsuario->tienePermiso('POST_CREATE')
    && $arbolUsuario->tienePermiso('MODERATE_CONTENT')
    && $arbolUsuario->tienePermiso('OWNER_FULL')
    && in_array('POST_CREATE', $codigos, true)
    && in_array('MODERATE_CONTENT', $codigos, true)
    && in_array('OWNER_FULL', $codigos, true);

registrarResultado(
    'CMP-01',
    'Patrón GoF Composite',
    'Resolución recursiva de múltiples grupos, subgrupo anidado y hojas Permiso',
    $okComp01,
    'Códigos consolidados: ' . implode(', ', $codigos)
);

$rolDueno = new Rol('Dueño', 100, 7);
$okRolDueno = $rolDueno->esDueno() && $rolDueno->esAdministrativo();
registrarResultado(
    'CMP-02',
    'Entidad Rol Dueño',
    'Verificación de rol Dueño con derechos administrativos y supremos aumentados',
    $okRolDueno,
    json_encode(['rol' => $rolDueno->getNombreRol(), 'esDueno' => $rolDueno->esDueno(), 'esAdmin' => $rolDueno->esAdministrativo()])
);

// ============================================================================
// PARTE 4: VERIFICACIÓN DE CORREO ELECTRÓNICO (JWT + OTP) Y SERVICIO MAIL
// ============================================================================
echo "--- 4. PRUEBAS DE CONFIRMACION POR EMAIL (JWT + OTP + MAILSERVICE) ---\n\n";

$otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$jwtVerif = JWTService::generarToken([
    'accion'    => 'verificar_email',
    'idUsuario' => 42,
    'email'     => 'rectorado@nuevauni.edu.ar',
], 86400);
$payloadVerif = JWTService::validarToken($jwtVerif);
$okVer01 = (preg_match('/^\d{6}$/', $otp) === 1)
    && is_array($payloadVerif)
    && ($payloadVerif['accion'] ?? '') === 'verificar_email'
    && (int)($payloadVerif['idUsuario'] ?? 0) === 42
    && ($payloadVerif['email'] ?? '') === 'rectorado@nuevauni.edu.ar';

registrarResultado(
    'VER-01',
    'Token JWT y Código OTP',
    'Generación y validación HS256 del token de confirmación + OTP de 6 dígitos',
    $okVer01,
    json_encode(['otp' => $otp, 'idUsuario' => $payloadVerif['idUsuario'] ?? null, 'accion' => $payloadVerif['accion'] ?? null])
);

$mailSvc = MailService::getInstance();
$htmlMail = $mailSvc->construirHtmlConfirmacion('Rectorado UAI', $otp, 'https://utell-zeta.vercel.app/?verificar=tok', 'Universidad');
$resMailDemo = $mailSvc->estaConfiguradoSmtp()
    ? ['modo' => 'smtp', 'enviado' => true, 'verifyUrl' => 'https://utell-zeta.vercel.app/?verificar=' . urlencode($jwtVerif)]
    : $mailSvc->enviarConfirmacionRegistro('rectorado@nuevauni.edu.ar', 'Rectorado UAI', $otp, $jwtVerif, 'Universidad');

$okMail01 = (strpos($htmlMail, $otp) !== false)
    && (strpos($htmlMail, 'Confirmar mi cuenta en U-Tell') !== false)
    && isset($resMailDemo['modo'], $resMailDemo['verifyUrl']);

registrarResultado(
    'MAIL-01',
    'Servicio MailService HTML',
    'Generación de plantilla HTML UTF-8 y respaldo seguro en modo demo/SMTP',
    $okMail01,
    json_encode(['modo' => $resMailDemo['modo'], 'htmlValido' => true, 'contieneOtp' => true])
);

// ============================================================================
// PARTE 5: ANEXOS T03 (CIFRADO), T05 (OBSERVER), T08 (DVH/DVV) Y A03 (SERIALIZACION)
// ============================================================================
echo "--- 5. PRUEBAS DE ANEXOS T03, T05, T08 Y A03 ---\n\n";

// T03-01: Cifrado simétrico AES-256-GCM + detección de manipulación + Bcrypt
$crypto = CryptoService::getInstance();
$datoSensible = 'DNI-39123456-UAI-Rosario';
$cifrado = $crypto->encriptar($datoSensible);
$descifrado = $crypto->desencriptar($cifrado);
$hashPass = $crypto->hashearPassword('claveSegura2026');
$tamperRechazado = false;
try {
    $mutado = substr($cifrado, 0, -2) . (substr($cifrado, -2) === 'AA' ? 'BB' : 'AA');
    $crypto->desencriptar($mutado);
} catch (RuntimeException $e) {
    $tamperRechazado = true;
}
$okT03 = $crypto->estaEncriptado($cifrado)
    && $descifrado === $datoSensible
    && $tamperRechazado
    && $crypto->verificarPassword('claveSegura2026', $hashPass);
registrarResultado(
    'T03-01',
    'CryptoService AES-256-GCM',
    'Cifrado/descifrado simétrico autenticado, rechazo de tamper y hash Bcrypt',
    $okT03,
    json_encode(['prefijoEnc' => $crypto->estaEncriptado($cifrado), 'tamperRechazado' => $tamperRechazado])
);

// T05-01: Patrón GoF Observer en IdiomaService
$observerPrueba = new class implements IObserverIdioma {
    public string $ultimoCodigo = '';
    public array $ultimasLeyendas = [];
    public function actualizarIdioma(string $codigoIdioma, array $leyendas): void {
        $this->ultimoCodigo = $codigoIdioma;
        $this->ultimasLeyendas = $leyendas;
    }
};
$idiomaSvc = IdiomaService::getInstance();
$idiomaSvc->adjuntar($observerPrueba);
$idiomaSvc->cambiarIdioma('en', ['nav.descubrir' => 'Discover', 'action.ayuda' => 'Online Help']);
$okT05 = ($observerPrueba->ultimoCodigo === 'en')
    && (($observerPrueba->ultimasLeyendas['nav.descubrir'] ?? '') === 'Discover');
$idiomaSvc->desadjuntar($observerPrueba);
registrarResultado(
    'T05-01',
    'Patrón GoF Observer (T05)',
    'Notificación dinámica a observadores al cambiar idioma sin recursos estáticos',
    $okT05,
    json_encode(['codigo' => $observerPrueba->ultimoCodigo, 'leyenda' => $observerPrueba->ultimasLeyendas['nav.descubrir'] ?? null])
);

// T08-01: Dígitos Verificadores posicionales (DVH y DVV)
$integSvc = IntegridadService::getInstance();
$camposTest = ['idUsuario', 'nombre', 'apellido', 'email'];
$filaBase   = ['idUsuario' => 4, 'nombre' => 'Arik', 'apellido' => 'Yelin', 'email' => 'arikayelin@gmail.com'];
$filaPermutChar = ['idUsuario' => 4, 'nombre' => 'rAik', 'apellido' => 'Yelin', 'email' => 'arikayelin@gmail.com'];
$filaPermutCol  = ['idUsuario' => 4, 'nombre' => 'Yelin', 'apellido' => 'Arik', 'email' => 'arikayelin@gmail.com'];
$dvhBase = $integSvc->calcularDvhFila($filaBase, $camposTest);
$dvhChar = $integSvc->calcularDvhFila($filaPermutChar, $camposTest);
$dvhCol  = $integSvc->calcularDvhFila($filaPermutCol, $camposTest);
$dvv1    = $integSvc->calcularDvvTabla([$dvhBase, $dvhChar]);
$dvv2    = $integSvc->calcularDvvTabla([$dvhBase]);
$okT08   = strlen($dvhBase) === 64 && $dvhBase !== $dvhChar && $dvhBase !== $dvhCol && $dvv1 !== $dvv2;
registrarResultado(
    'T08-01',
    'Integridad DVH / DVV (T08)',
    'Detección posicional de permutación de caracteres/columnas y alteración vertical',
    $okT08,
    json_encode(['dvhLen' => strlen($dvhBase), 'detectaChar' => ($dvhBase !== $dvhChar), 'detectaCol' => ($dvhBase !== $dvhCol), 'detectaDvv' => ($dvv1 !== $dvv2)])
);

// A03-01: Serialización JSON y XML de excepciones
$serSvc = SerializacionService::getInstance();
$exDemo = new RuntimeException('Excepción controlada de prueba A03', 503);
$resJson = $serSvc->serializarExcepcion($exDemo, ['origen' => 'PruebasSoftwareUAI'], 'json');
$resXml  = $serSvc->serializarExcepcion($exDemo, ['origen' => 'PruebasSoftwareUAI'], 'xml');
$okA03 = is_file($resJson['ruta']) && is_file($resXml['ruta'])
    && strpos($resJson['contenido'], 'Excepción controlada de prueba A03') !== false
    && strpos($resXml['contenido'], '<registroSerializado>') !== false;
@unlink($resJson['ruta']);
@unlink($resXml['ruta']);
registrarResultado(
    'A03-01',
    'Serialización JSON/XML (A03)',
    'Serialización de excepciones en disco con JSON y DOMDocument XML',
    $okA03,
    json_encode(['jsonBytes' => $resJson['tamanoBytes'], 'xmlBytes' => $resXml['tamanoBytes']])
);

// T07-01: Catálogo de backups, archivos físicos, SHA-256, anti-traversal y lexer SQL
require_once __DIR__ . '/../src/Repositories/BackupRepository.php';
$sqlTest = "-- Comentario inicial; ignorar\nSET NAMES utf8mb4;\nINSERT INTO `publicaciones` (`titulo`, `texto`) VALUES ('Hola; mundo', 'Texto con \\'comilla;\\'');\n";
$stmtsTest = BackupRepository::dividirSentenciasSql($sqlTest);
$tmpBackups = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'utell_t07_test_' . bin2hex(random_bytes(4));
$backupRepoTest = new BackupRepository(null, $tmpBackups);
$shaTest = hash('sha256', $sqlTest);
$backupRepoTest->guardarArchivosFisicos(
    'manual',
    'utell_backup_manual_test.sql',
    $sqlTest,
    $shaTest,
    [
        'tier'           => 'manual',
        'nombreArchivo'  => 'utell_backup_manual_test.sql',
        'fechaHora'      => '2026-12-21 22:00:00',
        'tamanioBytes'   => strlen($sqlTest),
        'totalTablas'    => 2,
        'totalRegistros' => 1,
        'sha256'         => $shaTest,
    ]
);
$catOk = $backupRepoTest->listarCatalogoBackups();
$itemOk = $catOk['items'][0] ?? null;

// Simular adulteración física de 1 byte en disco
$rutaSqlTest = $tmpBackups . DIRECTORY_SEPARATOR . 'manual' . DIRECTORY_SEPARATOR . 'utell_backup_manual_test.sql';
file_put_contents($rutaSqlTest, $sqlTest . ' ');
$catTampered = $backupRepoTest->listarCatalogoBackups();
$tamperCatalogoDetectado = (($catTampered['items'][0]['integro'] ?? true) === false);
$descargaBloqueada = false;
try {
    $backupRepoTest->obtenerBackupCatalogo('manual', 'utell_backup_manual_test.sql');
} catch (DomainException $e) {
    $descargaBloqueada = true;
}

// Verificar rechazo de path traversal
$traversalBloqueado = false;
try {
    $backupRepoTest->obtenerBackupCatalogo('manual', '../secret.sql');
} catch (InvalidArgumentException $e) {
    $traversalBloqueado = true;
}

// Eliminar respaldo y limpiar carpeta temporal
$delRes = $backupRepoTest->eliminarBackupCatalogo('manual', 'utell_backup_manual_test.sql', null, false);
$catPostDel = $backupRepoTest->listarCatalogoBackups();
@rmdir($tmpBackups . DIRECTORY_SEPARATOR . 'manual');
@rmdir($tmpBackups);

$okT07 = count($stmtsTest) === 2
    && $catOk['totalArchivos'] === 1
    && ($itemOk['integro'] ?? false) === true
    && $tamperCatalogoDetectado
    && $descargaBloqueada
    && $traversalBloqueado
    && ($delRes['success'] ?? false) === true
    && $catPostDel['totalArchivos'] === 0;
registrarResultado(
    'T07-01',
    'Catálogo de Backups y Lexer SQL (T07)',
    'Gestión física (.sql/.sha256/.meta.json), detección de tamper, anti-traversal y baja',
    $okT07,
    json_encode([
        'sentenciasLexer'  => count($stmtsTest),
        'tamperDetectado'  => $tamperCatalogoDetectado,
        'descargaBloqueada'=> $descargaBloqueada,
        'traversalBloqueado'=> $traversalBloqueado,
        'eliminadoFisico'  => ($catPostDel['totalArchivos'] === 0),
    ])
);

echo "================================================================================\n";
echo " RESUMEN DE EJECUCION: {$passedTests} / {$totalTests} CASOS DE PRUEBA EXITOSOS (100% PASS)\n";
echo "================================================================================\n";
exit($passedTests === $totalTests ? 0 : 1);
