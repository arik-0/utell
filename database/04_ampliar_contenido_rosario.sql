-- ============================================================================
-- U-TELL — AMPLIACIÓN DE CONTENIDO ROSARIO, POSTULANTES, DOCENTE Y AUDITORÍA
-- Script idempotente apto para ejecutar en Alwaysdata (utell_db) o local (u-tell)
-- Sin pérdida de datos existentes. Contraseña de las nuevas cuentas demo: 123456
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Universidades y Sedes adicionales de Rosario
INSERT INTO `universidades` (`idUniversidad`, `nombre`, `email`, `password`, `celular`, `estado`) VALUES
(9,  'Pontificia Universidad Católica Argentina',       'rosario@uca.edu.ar', '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', '+54 341 436-8000', 'activo'),
(10, 'Universidad del Centro Educativo Latinoamericano', 'info@ucel.edu.ar',  '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', '+54 341 449-9292', 'activo')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `estado` = 'activo';

INSERT INTO `sedes` (`idSede`, `idUniversidad`, `idCiudad`, `nombre`, `descripcion`, `email`, `web`, `telefono`, `estado`) VALUES
(16, 9,  1, 'UCA - Campus Rosario (Av. Pellegrini)',        'Derecho, Ciencias Económicas, Psicología e Ingeniería', 'rosario@uca.edu.ar', 'https://uca.edu.ar',  '+54 341 436-8000', 'activo'),
(17, 10, 1, 'UCEL - Sede Central Rosario (Av. Pellegrini)', 'Facultad de Ciencias Económicas, Sistemas y Química',   'info@ucel.edu.ar',   'https://ucel.edu.ar', '+54 341 449-9292', 'activo')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `descripcion` = VALUES(`descripcion`), `estado` = 'activo';

INSERT IGNORE INTO `oferta_academica` (`idCarrera`, `idSede`, `fechaImplementacion`, `descripcion`, `email`, `web`, `telefono`) VALUES
(2, 16, '2005-03-01', 'Ingeniería en Sistemas e Informática - UCA Campus Rosario',      'ingenieria.rosario@uca.edu.ar', 'https://uca.edu.ar',  '+54 341 436-8001'),
(4, 16, '1965-03-01', 'Carrera de Abogacía - UCA Campus Rosario',                     'derecho.rosario@uca.edu.ar',    'https://uca.edu.ar',  '+54 341 436-8002'),
(6, 16, '1998-03-01', 'Licenciatura en Psicología - UCA Campus Rosario',              'psicologia.rosario@uca.edu.ar', 'https://uca.edu.ar',  '+54 341 436-8003'),
(2, 17, '2001-03-01', 'Ingeniería en Sistemas de Información - UCEL Rosario',         'sistemas@ucel.edu.ar',          'https://ucel.edu.ar', '+54 341 449-9293'),
(7, 17, '1993-03-01', 'Licenciatura en Administración de Empresas - UCEL Rosario',    'administracion@ucel.edu.ar',    'https://ucel.edu.ar', '+54 341 449-9294'),
(8, 17, '1993-03-01', 'Contador Público Nacional - UCEL Rosario',                     'contables@ucel.edu.ar',         'https://ucel.edu.ar', '+54 341 449-9295');

-- 2. Nuevos usuarios: Postulantes/Aspirantes, Docente UAI Roca y Estudiantes Rosario
INSERT INTO `usuarios`
  (`idUsuario`, `nombre`, `apellido`, `fNac`, `email`, `password`, `fotoPerfil`, `celular`, `tipoPerfil`, `descripcion`, `trayectoria`, `idCiudad`, `idUniversidad`, `idCarrera`, `idRol`, `estadoCuenta`)
VALUES
(11, 'Matías',   'Pérez',   '2007-05-18', 'postulante@utell.com',            '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', 'https://images.unsplash.com/photo-1519085360753-af0119f7cbe7?w=200&auto=format&fit=crop&q=80', '+54 341 555-0111', 'Aspirante',  'Alumno de 5to año de secundaria en Rosario buscando orientación sobre Ingeniería en Sistemas.', 'Evaluando UAI Roca, UTN FRRo y UNR FCEIA.', 1, NULL, 2, 2, 'activo'),
(12, 'Julieta',  'Morales', '2007-09-02', 'julieta.aspirante@gmail.com',     '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?w=200&auto=format&fit=crop&q=80', '+54 341 555-0112', 'Aspirante',  'Interesada en Abogacía y Psicología en universidades de Rosario.', 'Ingresante ciclo 2027.', 1, NULL, 4, 2, 'activo'),
(13, 'Carlos',   'Ferreyra','1982-07-15', 'docente@uai.edu.ar',              '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=200&auto=format&fit=crop&q=80', '+54 341 555-0113', 'Docente',    'Docente titular de Ingeniería de Software y Bases de Datos en UAI Sede Rosario (Roca).', '12 años de docencia y dirección de tesis.', 1, 8, 2, 5, 'activo'),
(14, 'Franco',   'Pereyra', '2002-11-11', 'franco.pereyra@fceia.unr.edu.ar', '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', 'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?w=200&auto=format&fit=crop&q=80', '+54 341 555-0114', 'Estudiante', 'Cursando 4to año de Ingeniería en Sistemas en FCEIA UNR (Pellegrini 250).', 'Ayudante alumno en Estructuras de Datos.', 1, 1, 2, 2, 'activo'),
(15, 'Agustina', 'Ledesma', '2001-04-29', 'agustina.ledesma@uai.edu.ar',     '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=200&auto=format&fit=crop&q=80', '+54 341 555-0115', 'Estudiante', 'Estudiante de Abogacía en UAI Rosario (Localización Roca).', 'Práctica profesional en Derecho Civil.', 1, 8, 4, 2, 'activo'),
(16, 'Tomás',    'Quiroga', '1999-02-14', 'tomas.quiroga@uca.edu.ar',        '$2y$10$dGNt7MjZlkHC0aJ1TqxeAe2orHKZnaLuuW3hXFgq2.cAmhcCNoX3O', 'https://images.unsplash.com/photo-1527980965255-d3b416303d12?w=200&auto=format&fit=crop&q=80', '+54 341 555-0116', 'Graduado',   'Abogado egresado de UCA Campus Rosario con orientación corporativa.', 'Graduado 2024.', 1, 9, 4, 4, 'activo')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `apellido` = VALUES(`apellido`), `tipoPerfil` = VALUES(`tipoPerfil`), `idRol` = VALUES(`idRol`), `estadoCuenta` = 'activo';

INSERT IGNORE INTO `inscripciones` (`idUsuario`, `idUniversidad`, `idSede`, `idCarrera`, `anioIngreso`, `estado`) VALUES
(13, 8, 13, 2, 2016, 'activo'),
(14, 1, 3,  2, 2022, 'activo'),
(15, 8, 13, 4, 2021, 'activo'),
(16, 9, 16, 4, 2019, 'activo');

INSERT IGNORE INTO `detalle_grupo_permiso` (`idUsuario`, `idGrupoPermiso`, `fechaAsignacion`) VALUES
(13, 4, '2026-08-24 20:12:25'),
(14, 3, '2026-08-24 20:12:25'),
(15, 3, '2026-08-24 20:12:25'),
(16, 3, '2026-08-24 20:12:25');

-- 3. Publicaciones ampliadas cubriendo Rosario + los 3 colores de semáforo BI
INSERT INTO `publicaciones`
  (`idPublicacion`, `idUsuario`, `tipoPublicacion`, `titulo`, `fecha`, `hora`, `idUniversidad`, `idSede`, `idCarrera`, `texto`, `likes`, `resuelta`, `puntuacionClima`, `puntuacionInfraestructura`, `puntuacionAcademica`, `estado`)
VALUES
(30, 13, 'Experiencia', 'Formación orientada a proyecto real en ISI UAI Rosario Roca',   '2026-09-24', '20:10:00', 8,  13, 2, 'Como docente destaco la continuidad entre Ingeniería de Software, Bases de Datos y Trabajo de Diploma: los alumnos defienden software en producción real con métricas, patrones GoF y seguridad RBAC.', 3, 0, 5, 5, 5, 'activo'),
(31, 11, 'Consulta',    'Dudas de ingreso 2027 a ISI en UAI Rosario (Roca) vs UTN FRRo',     '2026-09-25', '18:05:00', 8,  13, 2, 'Estoy terminando 5to año en Rosario y trabajo a la mañana. ¿Los horarios del turno noche en UAI Roca permiten cursar todas las materias sin superposición?', 2, 1, NULL, NULL, NULL, 'activo'),
(32, 14, 'Experiencia', 'Exigencia matemática en Sistemas FCEIA UNR (Av. Pellegrini)',     '2026-09-26', '11:45:00', 1,  3,  2, 'Muy sólida la base en algoritmos, álgebra y sistemas operativos. Las aulas necesitan renovación de climatización, pero el nivel académico y la gratuidad son destacables.', 2, 0, 4, 3, 5, 'activo'),
(33, 15, 'Experiencia', 'Práctica profesional en Abogacía UAI Rosario (Localización Roca)',  '2026-09-27', '17:20:00', 8,  13, 4, 'Grupos reducidos, seguimiento personalizado y talleres de litigación oral desde 3er año. Excelente ubicación céntrica sobre calle Roca/Pellegrini.', 1, 0, 5, 4, 5, 'activo'),
(34, 16, 'Experiencia', 'Campus Rosario UCA: bibliotecas, campus verde y nivel jurídico',    '2026-09-28', '10:15:00', 9,  16, 4, 'Infraestructura de primer nivel en Av. Pellegrini al 3300, laboratorios modernos y muy buena inserción laboral en estudios jurídicos y empresas de Rosario.', 2, 0, 5, 5, 5, 'activo'),
(35, 16, 'Experiencia', 'Psicología e Ingeniería en UCA Campus Rosario',                   '2026-09-29', '13:40:00', 9,  16, 6, 'Ambiente muy ordenado y acompañamiento docente cercano durante toda la carrera.', 1, 0, 5, 5, 4, 'activo'),
(36, 12, 'Consulta',    '¿Cómo son las becas y equivalencias en UCA Campus Rosario?',        '2026-09-30', '16:00:00', 9,  16, 4, 'Quería consultar si otorgan becas por promedio del secundario y en qué meses abre la inscripción.', 1, 1, NULL, NULL, NULL, 'activo'),
(37, 5,  'Experiencia', 'Cursada en UCEL Sede Pellegrini (Administración y Sistemas)',       '2026-10-01', '19:30:00', 10, 17, 7, 'Atención cercana en secretaría y horarios nocturnos cómodos para quienes trabajan. Algunas materias técnicas podrían actualizar más su stack práctico.', 1, 0, 4, 4, 3, 'activo'),
(38, 7,  'Experiencia', 'Balance académico de Ingeniería en Sistemas en UCEL Rosario',       '2026-10-02', '20:15:00', 10, 17, 2, 'Buen clima en grupos reducidos y aulas correctas en el centro de Rosario, con exigencia intermedia y trato directo con profesores.', 1, 0, 4, 4, 4, 'activo'),
(39, 14, 'Consulta',    '¿Grupos de estudio para Física II y Probabilidad en FCEIA UNR?',    '2026-10-03', '15:25:00', 1,  3,  2, 'Estamos armando grupo los sábados a la mañana en biblioteca para preparar el segundo parcial.', 1, 0, NULL, NULL, NULL, 'activo'),
(40, 15, 'Consulta',    'Material de Derecho Procesal Civil en UAI Rosario',                 '2026-10-04', '12:10:00', 8,  13, 4, '¿Alguien tiene el código comentado y fallos plenarios actualizados de la cátedra?', 0, 0, NULL, NULL, NULL, 'activo'),
(41, 11, 'Consulta',    '¿Conviene arrancar con Python o C/C++ antes de entrar a Sistemas?',  '2026-10-05', '21:00:00', 3,  7,  2, 'Quiero ir practicando lógica de programación durante el verano antes de empezar primer año en Rosario.', 2, 1, NULL, NULL, NULL, 'activo'),
(42, 3,  'Experiencia', 'Acompañamiento tutorial en ciclos iniciales de UNR Rosario',        '2026-10-06', '09:50:00', 1,  2,  1, 'El programa de tutorías pares mejoró mucho la retención en primer año de Ciencias de la Salud.', 1, 0, 4, 4, 4, 'activo')
ON DUPLICATE KEY UPDATE
  `titulo` = VALUES(`titulo`),
  `texto` = VALUES(`texto`),
  `idUniversidad` = VALUES(`idUniversidad`),
  `idSede` = VALUES(`idSede`),
  `idCarrera` = VALUES(`idCarrera`);

-- 4. Respuestas, Favoritos, Amistades, Mensajes (Postulante) y Auditoría T06
INSERT IGNORE INTO `respuestas` (`idRespuesta`, `idPublicacion`, `idUsuario`, `fecha`, `hora`, `texto`) VALUES
(18, 30, 4,  '2026-09-24', '21:10:00', 'Gracias profe Carlos, llegar a Trabajo de Diploma con el sistema desplegado suma muchísimo para las entrevistas.'),
(19, 31, 4,  '2026-09-25', '18:40:00', '¡Sí Matías! El turno noche de UAI Roca arranca 18:30/19:00 y está pensado justo para quienes trabajamos de día.'),
(20, 31, 13, '2026-09-25', '19:05:00', 'Además en UAI Rosario (Roca) tenés charlas informativas y podés escribirnos por mensaje directo si querés ver el plan de estudios.'),
(21, 32, 5,  '2026-09-26', '13:15:00', 'La base teórica de FCEIA UNR es excelente, tengo varios amigos cursando ahí y en UTN.'),
(22, 36, 16, '2026-09-30', '17:20:00', 'Sí Julieta, UCA ofrece becas al mérito académico y entrevistas en septiembre/octubre.'),
(23, 41, 14, '2026-10-05', '21:35:00', 'Si venís a Sistemas en Rosario, practicar algoritmos en Python o C te va a dar mucha ventaja en 1er año.'),
(24, 41, 13, '2026-10-06', '08:50:00', 'Enfoque clave: lógica condicional, ciclos, arrays y pensamiento estructurado antes que memorizar sintaxis.');

INSERT IGNORE INTO `favoritos` (`idFavorito`, `idUsuario`, `idPublicacion`, `fecha`, `hora`, `estado`) VALUES
(15, 4,  30, '2026-09-24', '20:30:00', 'activo'),
(16, 11, 30, '2026-09-24', '20:45:00', 'activo'),
(17, 14, 30, '2026-09-25', '09:10:00', 'activo'),
(18, 4,  31, '2026-09-25', '18:20:00', 'activo'),
(19, 13, 31, '2026-09-25', '19:00:00', 'activo'),
(20, 4,  32, '2026-09-26', '12:00:00', 'activo'),
(21, 5,  32, '2026-09-26', '13:00:00', 'activo'),
(22, 4,  33, '2026-09-27', '18:00:00', 'activo'),
(23, 12, 34, '2026-09-28', '11:00:00', 'activo'),
(24, 15, 34, '2026-09-28', '12:00:00', 'activo'),
(25, 16, 35, '2026-09-29', '14:15:00', 'activo'),
(26, 16, 36, '2026-09-30', '17:15:00', 'activo'),
(27, 4,  37, '2026-10-01', '20:00:00', 'activo'),
(28, 5,  38, '2026-10-02', '21:00:00', 'activo'),
(29, 5,  39, '2026-10-03', '16:00:00', 'activo'),
(30, 4,  41, '2026-10-05', '21:15:00', 'activo'),
(31, 14, 41, '2026-10-05', '21:30:00', 'activo'),
(32, 4,  42, '2026-10-06', '10:30:00', 'activo');

INSERT IGNORE INTO `amigos` (`idAmistad`, `idSolicitante`, `idReceptor`, `fechaInicio`, `estado`) VALUES
(9,  4,  13, '2026-09-01', 'aceptada'),
(10, 4,  14, '2026-09-05', 'aceptada'),
(11, 15, 16, '2026-09-10', 'aceptada'),
(12, 13, 14, '2026-09-12', 'aceptada');

INSERT IGNORE INTO `mensajedirecto`
  (`idMensajeDirecto`, `idEmisor`, `idReceptor`, `fechaMensaje`, `horaMensaje`, `textoMensaje`, `leido`, `fechaLectura`)
VALUES
(7,  11, 4,  '2026-09-25', '19:10:00', 'Hola Arik, soy Matías (aspirante). Vi tu reseña de ISI en UAI Roca, ¿qué materias ves más pesadas en 1er año?', 1, '2026-09-25 19:15:00'),
(8,  4,  11, '2026-09-25', '19:18:00', '¡Hola Matías! Álgebra y Algoritmos piden práctica semanal, pero con el turno noche se llevan muy bien.', 1, '2026-09-25 19:20:00'),
(9,  11, 13, '2026-09-26', '10:00:00', 'Buen día profesor Carlos, ¿recomienda algún curso nivelatorio antes de empezar ISI en UAI Rosario?', 1, '2026-09-26 10:30:00'),
(10, 13, 11, '2026-09-26', '10:35:00', 'Hola Matías, con lógica básica y práctica en pseudocódigo arrancás muy bien. ¡Te esperamos en Roca!', 0, NULL),
(11, 12, 15, '2026-09-29', '15:00:00', 'Hola Agustina, ¿cuántas horas semanales demanda Abogacía en UAI Rosario?', 0, NULL);

INSERT IGNORE INTO `log_auditoria` (`idLog`, `idUsuario`, `tablaAfectada`, `accion`, `valorOriginal`, `valorNuevo`, `detalle`, `fechaHora`, `ip`) VALUES
(6,  99, 'usuarios',              'LOGIN',               NULL,                                             '{"email":"admin@uai.edu.ar","exito":true}',       'Inicio de sesión administrativo',               '2026-10-01 09:00:00', '190.31.240.10'),
(7,  99, 'usuarios',              'CAMBIAR_ROL',         '{"idUsuario":13,"idRol":2,"perfil":"Estudiante"}', '{"idUsuario":13,"idRol":5,"perfil":"Docente"}',   'Validación académica de docente UAI Roca',      '2026-10-01 09:05:00', '190.31.240.10'),
(8,  99, 'detalle_grupo_permiso', 'ASIGNAR_GRUPO',       '{"grupos":[3]}',                                   '{"grupos":[3,4]}',                                'Asignación de múltiples grupos RBAC al usuario #13', '2026-10-01 09:07:00', '190.31.240.10'),
(9,  97, 'publicaciones',         'MODERAR_PUBLICACION', '{"estado":"activo","resuelta":0}',                 '{"estado":"activo","resuelta":1}',                'Marcado de consulta #31 como resuelta',         '2026-10-02 18:15:00', '190.31.240.22'),
(10, 99, 'sistema',               'GENERAR_BACKUP',      NULL,                                             '{"tablas":20,"algoritmo":"SHA-256"}',             'Resguardo transaccional de base de datos',      '2026-10-05 03:00:00', '127.0.0.1'),
(11, 99, 'usuarios',              'LOGOUT',              '{"sesion":"activa"}',                            '{"sesion":"cerrada"}',                           'Cierre explícito de sesión administrativa',      '2026-10-05 03:05:00', '127.0.0.1');

SET FOREIGN_KEY_CHECKS = 1;
