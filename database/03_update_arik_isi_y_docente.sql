-- ============================================================================
-- U-TELL — ACTUALIZACIÓN PUNTUAL EN PRODUCCIÓN / LOCAL
-- 1) Renombra la cuenta docente idUsuario = 3 (antes Tamara Ajun) a Laura Méndez
-- 2) Reemplaza todos los posteos previos de Arik por publicaciones sobre
--    Ingeniería en Sistemas Informáticos (ISI) en UAI Rosario (Localización Roca)
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Renombrar cuenta docente
UPDATE `usuarios`
SET `nombre` = 'Laura',
    `apellido` = 'Méndez',
    `email` = 'laura.mendez@unr.edu.ar'
WHERE `idUsuario` = 3
   OR `email` = 'tamaraajun@hotmail.com'
   OR (`nombre` = 'Tamara' AND `apellido` = 'Ajun');

-- 2. Resolver IDs reales dinámicamente (con fallback a los del seed estándar)
SET @idArik = COALESCE(
    (SELECT `idUsuario` FROM `usuarios` WHERE `email` LIKE '%arik%' OR `idUsuario` = 4 ORDER BY `idUsuario` ASC LIMIT 1),
    4
);
SET @idUai = COALESCE(
    (SELECT `idUniversidad` FROM `universidades` WHERE `nombre` LIKE '%Abierta Interamericana%' OR `idUniversidad` = 8 LIMIT 1),
    8
);
SET @idSedeRoca = COALESCE(
    (SELECT `idSede` FROM `sedes` WHERE `idUniversidad` = @idUai AND (`nombre` LIKE '%Roca%' OR `nombre` LIKE '%Rosario%') ORDER BY `idSede` ASC LIMIT 1),
    13
);
SET @idIsi = COALESCE(
    (SELECT `idCarrera` FROM `carreras` WHERE `nombre` LIKE '%Sistemas%' ORDER BY `idCarrera` ASC LIMIT 1),
    2
);

-- Asegurar inscripción académica de Arik en ISI — UAI Rosario (Roca)
UPDATE `usuarios`
SET `idUniversidad` = @idUai,
    `idCarrera`     = @idIsi
WHERE `idUsuario` = @idArik;

-- 3. Borrar todos los posteos anteriores de Arik (respuestas y favoritos asociados caen por CASCADE)
DELETE FROM `publicaciones`
WHERE `idUsuario` = @idArik;

-- 4. Insertar los nuevos posteos de Arik exclusivamente sobre ISI en UAI Rosario (Localización Roca)
INSERT INTO `publicaciones`
  (`idUsuario`, `tipoPublicacion`, `titulo`, `fecha`, `hora`, `idUniversidad`, `idSede`, `idCarrera`, `texto`, `likes`, `resuelta`, `puntuacionClima`, `puntuacionInfraestructura`, `puntuacionAcademica`, `estado`)
VALUES
  (
    @idArik,
    'Experiencia',
    'Mi experiencia cursando ISI en UAI Rosario (Localización Roca)',
    '2026-09-15',
    '10:30:00',
    @idUai,
    @idSedeRoca,
    @idIsi,
    'Excelente nivel práctico en Ingeniería en Sistemas Informáticos en la sede UAI Rosario (Localización Roca). Las cátedras de Ingeniería de Software, Bases de Datos y Trabajo de Diploma te preparan con proyectos reales en N-Capas y patrones de diseño.',
    2,
    0,
    5,
    5,
    5,
    'activo'
  ),
  (
    @idArik,
    'Consulta',
    'Consultas de cursada en ISI — UAI Rosario (Localización Roca)',
    '2026-09-20',
    '19:15:00',
    @idUai,
    @idSedeRoca,
    @idIsi,
    '¿Alguien cursó Ingeniería de Software y Trabajo de Diploma en el turno noche de UAI Rosario (Localización Roca)? Quería consultar recomendaciones de bibliografía para patrones GoF y métricas UCP.',
    1,
    0,
    NULL,
    NULL,
    NULL,
    'activo'
  );

-- 5. Verificación rápida de resultados
SELECT `idUsuario`, `nombre`, `apellido`, `email`, `tipoPerfil`
FROM `usuarios`
WHERE `idUsuario` IN (3, @idArik);

SELECT `idPublicacion`, `idUsuario`, `tipoPublicacion`, `titulo`, `idUniversidad`, `idSede`, `idCarrera`, `estado`
FROM `publicaciones`
WHERE `idUsuario` = @idArik;
