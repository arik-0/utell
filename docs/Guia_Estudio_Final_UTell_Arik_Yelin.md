# Guía de Estudio y Defensa Final — U-TELL (Ingeniería de Software / Trabajo de Diploma)

> [!TIP]
> **Cómo usar esta guía:** Está organizada en el mismo orden en que el **Ing. Pablo Audoglio** y el tribunal evalúan la defensa oral: **1) Guion de presentación (15 min)**, **2) Machete teórico-práctico por punto de la rúbrica**, **3) Las 15 preguntas clásicas del tribunal con respuesta exacta** y **4) El recorrido paso a paso para la Demo en vivo**.

---

## 1. Guion para tu Exposición Oral (Estructura de 15 minutos)

### Minuto 0 a 2 — El Problema, la Motivación y el Objetivo (Puntos G00, G01, G02)
* **Qué decir:**
  * *"Buenas tardes. Mi proyecto es **U-Tell (UT)**, una plataforma colaborativa de orientación y experiencia universitaria enfocada inicialmente en las universidades de Rosario y expandible a nivel nacional."*
  * **Motivación (¿Por qué?):** *"Hoy un estudiante de último año de secundaria elige qué y dónde estudiar basándose en folletos publicitarios o comentarios dispersos en redes sociales sin verificar. Esa asimetría de información genera frustración vocacional y una alta tasa de deserción en el primer año."*
  * **Objetivo General:** *"Desarrollar e implementar una plataforma que centralice experiencias validadas de estudiantes y docentes y habilite el contacto directo con los aspirantes para mejorar su toma de decisiones y reducir la deserción temprana."*

### Minuto 2 a 5 — Gestión del Proyecto: Métricas y Riesgos (Punto G05)
* **Métricas (UCP):**
  * *"Para estimar el esfuerzo utilicé **Puntos de Casos de Uso (UCP)** sobre los **13 Casos de Uso (`CU1–CU13`)** y **4 actores** del sistema. Obtuve un peso de actores sin ajustar `UAW = 11` y de casos de uso `UUCW = 150` (`UUCP = 161`). Aplicando el factor técnico `TCF = 1.125` (por arquitectura desacoplada, seguridad JWT y rendimiento) y el ambiental `ECF = 0.725`, el tamaño funcional resultó en **`131.32 UCP`**, equivalentes a **`420 horas hombre`** (`3.2 hh/UCP`) distribuidas en 5 fases."*
* **Gestión de Riesgos:**
  * *"Evalué los riesgos por `Probabilidad × Impacto` en escala de 1 a 25, fijando la **Línea Base en `ER ≥ 9`**. Los 4 riesgos sobre la línea base fueron: 1) Inyección SQL / vulneración de endpoints (`ER = 15`), 2) Falsa identidad académica en reseñas (`ER = 12`), 3) Desfase de esquema de BD en despliegues (`ER = 12`) y 4) Spam en mensajería privada (`ER = 9`). Para cada uno definí planes de Prevención, Minimización, Contingencia e Indicadores de Monitoreo."*

### Minuto 5 a 8 — Las 2 Iteraciones CORE y el Diseño UML (Punto N00)
* **Iteración 1 (Ingeniería de Software) — Publicaciones e Interacciones (`CU1–CU11`):**
  * *"Es el núcleo de contenido de U-Tell. Discrimina polimórficamente entre una **Consulta** (pregunta abierta que puede publicar cualquier aspirante) y una **Experiencia** (reseña restringida a Estudiantes, Graduados y Docentes verificados, que exige calificar del 1 al 5 **Rigor Académico**, **Infraestructura** y **Clima**). El muro incorpora estrategias dinámicas de ordenamiento y **filtros avanzados en cascada** por Universidad, Sede y Carrera."*
* **Iteración 2 (Trabajo de Diploma) — Mensajería Privada Directa (`CU12`, `CU13`):**
  * *"Cierra el circuito de orientación directa. Incorpora la regla de negocio de **Vínculo Habilitante**: para evitar spam, solo podés enviar mensajes si existe una **Amistad activa (`CU11`)** o si participa un **Postulante** consultando a un perfil académico validado. Modela además la máquina de estados del mensaje (`Enviado → Entregado → Leído`) y el borrado unilateral («Eliminar para mí»)."*

### Minuto 8 a 11 — Arquitectura N-Capas y los Patrones GoF (Punto T01)
* **Arquitectura:** *"Cliente Web **SPA en Vue.js 3** (Pinia, Vue Router, Axios, Chart.js) totalmente desacoplado que consume vía HTTPS/JSON una **API REST en PHP 8 + Slim 3** (`115` endpoints) estructurada en N-Capas: Rutas/Controladores + Middlewares (`AuthMiddleware`) → Capa de Servicios (`10` Services) / Facades / Factories / Strategies → Capa de Dominio (Modelos encapsulados) → Capa de Acceso a Datos (Repositorios con PDO Prepared Statements) → MySQL InnoDB (`20` tablas)."*
* **Los 5 Patrones GoF implementados en código (cubriendo Creacional, Estructural y Comportamiento):**
  1. **Creacional:** **`Factory Method`** en [`PublicacionFactory`](file:///c:/xampp/htdocs/utell/api/src/Factories/PublicacionFactory.php) (instancia y normaliza `Experiencia` vs. `Consulta`) + **`Singleton`** en [`db::getInstance()`](file:///c:/xampp/htdocs/utell/api/src/config/db.php) y [`MailService::getInstance()`](file:///c:/xampp/htdocs/utell/api/src/Services/MailService.php).
  2. **Estructural:** **`Facade`** en [`DashboardFacade`](file:///c:/xampp/htdocs/utell/api/src/Facades/DashboardFacade.php) (unifica los 3 niveles de *Drill-Down* del Tablero BI) + **`Composite`** en [`ComponenteSeguridad`](file:///c:/xampp/htdocs/utell/api/src/Models/ComponenteSeguridad.php) / [`GrupoPermiso`](file:///c:/xampp/htdocs/utell/api/src/Models/GrupoPermiso.php) / [`Permiso`](file:///c:/xampp/htdocs/utell/api/src/Models/Permiso.php) (jerarquía RBAC recursiva con `idGrupoPadre` y múltiples grupos por usuario).
  3. **De Comportamiento:** **`Strategy`** en [`IFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/IFeedStrategy.php) ([`ParaTiFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/ParaTiFeedStrategy.php) por afinidad académica vs. [`TuRedFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/TuRedFeedStrategy.php) por red de amigos).

### Minuto 11 a 15 — Seguridad, Registro Institucional, Tablero BI, Auditoría, Resguardo y Pruebas (T02–T09 + Demo)
* Mostrar en vivo:
  * **Registro y Confirmación de Email (`Register.vue` + `MailService.php`):** selección entre *Comunidad* o *Cuenta Universidad* (con alta de nueva institución) y verificación por OTP de 6 dígitos o enlace JWT.
  * **Tablero BI ([`DashboardView.vue`](file:///c:/xampp/htdocs/utell/app/src/views/DashboardView.vue)):** 3 niveles de *Drill-Down*, semáforo institucional, gráficos Chart.js y **exportación en CSV y PDF**.
  * **Panel de Seguridad, ABM, Auditoría y Resguardo ([`ModeracionView.vue`](file:///c:/xampp/htdocs/utell/app/src/views/ModeracionView.vue)):** con sus **6 pestañas** (*Publicaciones*, *Usuarios y Claves*, *Roles, Grupos y Permisos*, *Catálogos ABM*, *Auditoría T06* con exportación CSV/PDF y *Resguardo T07* SQL + `SHA-256`).
  * **Cierre en consola (`PruebasSoftwareUAI.php`):** ejecución en vivo de los **`14 / 14` casos automatizados (`100% PASS`)**.

---

## 2. Machete Conceptual por Punto de la Cátedra (Lo que tenés que saber distinguir)

### A. Diferencias Clave en los Diagramas UML (Correcciones típicas de Audoglio)
| Artefacto | Qué muestra | Regla de Oro de la Cátedra |
| :--- | :--- | :--- |
| **Diagrama de Actividad** | El flujo de trabajo del proceso de negocio paso a paso. | Debe hacerse **con calles (*swimlanes*)** separando quién ejecuta cada acción (Usuario, Interfaz SPA, API/Servicios, Base de Datos), nunca como bloques sueltos. |
| **Diagrama de Transición de Estados** | Los estados por los que pasa **una sola entidad** a lo largo de su vida (ej. `Mensaje`: *Enviado → Entregado → Leído → Oculto*). | Las flechas son **eventos/transiciones** y debe incluir **notas con las reglas de negocio** que gobiernan el cambio de estado. |
| **Diagrama de Casos de Uso** | Interacción funcional entre Actores y el Sistema. | No atomizar acciones triviales. **`<<include>>`** = paso obligatorio reutilizable (la flecha apunta al caso incluido, ej. *Validar Autenticación*, *Registrar Auditoría*). **`<<extend>>`** = comportamiento opcional/condicional (la flecha apunta desde la extensión hacia el caso base, ej. *Modificar Perfil* extiende a *Gestionar Perfil*). |
| **Diagrama de Dominio Actualizado** | Las clases conceptuales del problema y cómo se asocian. | **¡PROHIBIDO poner métodos y prohibido poner `idForaneo` como atributo!** En lugar de poner `idUniversidad: int` dentro de `Publicacion`, se dibuja la línea de asociación hacia la clase `Universidad` con su multiplicidad (`*` a `1`). |
| **Diagrama de Clases de Diseño** | La estructura orientada a objetos real del software. | **Lleva atributos (con visibilidad `-`, `#`, `+`) y lleva métodos.** Muestra la herencia (`Persona ◁─ Usuario`; `Publicacion` abstracta `◁─ Experiencia` y `Consulta`; `ComponenteSeguridad ◁─ Permiso` y `GrupoPermiso`) y las clases `Service` y `Repository`. |
| **Diagrama de Robustez (ICONIX)** | El puente entre el Análisis (Qué) y el Diseño (Cómo). | Conecta los 4 estereotipos: **Actor → Boundary** (Vistas `.vue`) **→ Control** (Rutas/Servicios `.php`) **→ Entity** (Modelos/Tablas). Regla: un Actor solo habla con un Boundary; una Entity solo habla con un Control. |
| **DER (Entidad-Relación)** | El modelo físico relacional implementado en MySQL. | Acá **sí** van las tablas físicas (`20` tablas), las claves primarias (`PK`), las claves foráneas (`FK`) y la cardinalidad pata de gallo (`1:N`, `N:M` resueltas con tablas intermedias como `detalle_grupo_permiso`, `grupos_permiso_permisos` y `oferta_academica`). |

---

### B. Los Patrones GoF de U-Tell Explicados en 30 Segundos Cada Uno

1. **Patrón Creacional — `Factory Method` ([`PublicacionFactory`](file:///c:/xampp/htdocs/utell/api/src/Factories/PublicacionFactory.php)):**
   * **Problema que resuelve:** Evitar que `PublicacionService` tenga lógica acoplada para validar e instanciar distintos tipos de publicaciones (`Experiencia` vs. `Consulta`).
   * **Cómo funciona en U-Tell:** `PublicacionFactory::crear($datos)` recibe el payload crudo, verifica las invariantes comunes (`idUsuario > 0`, `texto` y `titulo` no vacíos) y bifurca la parametrización: si es `Experiencia`, normaliza y acota los tres puntajes (`puntuacionClima`, `puntuacionInfraestructura`, `puntuacionAcademica`) en el rango `[1.0..5.0]`; si es `Consulta`, inicializa `resuelta = false`.
   * *(Bonus Creacional)*: **`Singleton`** en [`db::getInstance()`](file:///c:/xampp/htdocs/utell/api/src/config/db.php) (única conexión PDO por request) y [`MailService::getInstance()`](file:///c:/xampp/htdocs/utell/api/src/Services/MailService.php) (configuración SMTP compartida).

2. **Patrón Estructural — `Facade` ([`DashboardFacade`](file:///c:/xampp/htdocs/utell/api/src/Facades/DashboardFacade.php)):**
   * **Problema que resuelve:** El Tablero Ejecutivo BI necesita cruzar 6 tablas (`universidades`, `sedes`, `oferta_academica`, `carreras`, `publicaciones`, `respuestas`), calcular promedios ponderados, clasificar semáforos (`VERDE`, `AMARILLO`, `ROJO`) y armar 3 niveles de *Drill-Down*. Si el controlador o el frontend llamaran a cada repositorio por separado, habría un acoplamiento extremo.
   * **Cómo funciona en U-Tell:** `DashboardFacade` expone 3 métodos simples de alto nivel (`obtenerPanoramaGlobal()`, `obtenerDesgloseUniversidad($idUni)`, `obtenerDetalleCarrera($idSede, $idCarrera)`) que encapsulan toda la complejidad analítica y devuelven el JSON listo para Chart.js y para exportar a CSV/PDF.
   * *(Segundo Patrón Estructural)*: **`Composite`** en [`ComponenteSeguridad`](file:///c:/xampp/htdocs/utell/api/src/Models/ComponenteSeguridad.php) (abstracto), [`Permiso`](file:///c:/xampp/htdocs/utell/api/src/Models/Permiso.php) (hoja) y [`GrupoPermiso`](file:///c:/xampp/htdocs/utell/api/src/Models/GrupoPermiso.php) (compuesto). Permite tratar de forma uniforme permisos atómicos, grupos con jerarquía padre-hijo (`idGrupoPadre`, con validación anti-ciclos en `SeguridadRepository`) y múltiples grupos asignados a un mismo usuario en `detalle_grupo_permiso`, respetando además la protección jerárquica del rol **`Dueño`** (`idRol = 7`).

3. **Patrón de Comportamiento — `Strategy` ([`IFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/IFeedStrategy.php)):**
   * **Problema que resuelve:** El muro principal (CU4) debe poder cambiar su algoritmo de recomendación dinámicamente sin llenar `PublicacionService` de `if/else` gigantes.
   * **Cómo funciona en U-Tell:** Define la interfaz `IFeedStrategy` con el método `obtenerFeed(int $idUsuario): array`. Tiene dos estrategias concretas: [`ParaTiFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/ParaTiFeedStrategy.php) (ordena por afinidad académica y relevancia general) y [`TuRedFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/TuRedFeedStrategy.php) (filtra exclusivamente publicaciones de amigos activos en la tabla `amigos`). `PublicacionService::obtenerFeedSegunEstrategia(IFeedStrategy $strategy, $idUsuario)` delega la ejecución polimórficamente y luego aplica los filtros opcionales del feed.

---

### C. Pruebas de Caja Blanca y Caja Negra (Punto T09 — Explicación Matemática)

#### 1. Caja Blanca (Método de la Ruta Básica de McCabe sobre `PublicacionFactory::crear()`)
* **Qué evalúa:** La estructura interna del código del método `PublicacionFactory::crear()` (todas las sentencias y todas las decisiones lógicas `if/else` al menos una vez).
* **Cómo calculaste la Complejidad Ciclomática `V(G)` (sincronizado con Sección 20 de tu PDF):**
  En el grafo de flujo de control (CFG) de `PublicacionFactory::crear()` tenemos **`N = 10` nodos**, **`E = 13` aristas** y **`P = 4` nodos predicado** (`N2`: `idUsuario <= 0`, `N4`: `empty(texto)`, `N5`: `empty(titulo)`, `N6`: `tipo === 'Experiencia'`).
  Las 3 fórmulas de McCabe dan siempre el mismo número:
  1. **Por Aristas y Nodos:** `V(G) = E - N + 2 = 13 - 10 + 2 = 5`
  2. **Por Nodos Predicado:** `V(G) = P + 1 = 4 + 1 = 5`
  3. **Por Regiones del grafo:** `V(G) = 4 regiones cerradas + 1 región externa = 5`
* **Qué significa `V(G) = 5`:** Que existen exactamente **5 caminos linealmente independientes** (cada uno introduce al menos una arista nueva) y por lo tanto se necesitan como mínimo **5 casos de prueba (`CB-01` a `CB-05`)** para lograr el `100%` de cobertura de ramas. Como `V(G) = 5 ≤ 10`, el método tiene baja complejidad, bajo riesgo y alta mantenibilidad según el estándar de McCabe.

#### 2. Caja Negra (Partición Equivalente + Análisis de Valores Límite)
* **Qué evalúa:** Las entradas y salidas según la especificación funcional, sin mirar el código interno.
* **Partición Equivalente:** Divide el dominio de entrada en clases válidas e inválidas (para los puntajes de una `Experiencia` cuyo rango válido es `[1..5]`: Partición Inválida Inferior `< 1`, Partición Válida `[1..5]`, Partición Inválida Superior `> 5`).
* **Análisis de Valores Límite (AVL):** Como la mayoría de los errores ocurren en las fronteras, se prueban los bordes exactos y sus adyacentes: **`0`** (`mín - 1`), **`1`** (`mín`), **`5`** (`máx`) y **`6`** (`máx + 1`).

#### 3. Suite Automatizada Ejecutable ([`api/tests/PruebasSoftwareUAI.php`](file:///c:/xampp/htdocs/utell/api/tests/PruebasSoftwareUAI.php))
Al ejecutar `php api/tests/PruebasSoftwareUAI.php` corren **14 casos de prueba verificables (`14 / 14 PASS`)**:
* **`CB-01` a `CB-05`:** las 5 rutas de Caja Blanca (validaciones de `PublicacionFactory::crear()` + instanciación inicial de `Mensaje`).
* **`CN-01` a `CN-05`:** Caja Negra PE + AVL sobre puntajes (`0/-2 → 1.0`, `1 → 1.0`, `4/5/4`, `5 → 5.0`, `6/10/99 → 5.0`).
* **`CMP-01` y `CMP-02`:** resolución recursiva del patrón GoF `Composite` (`Permiso`, `GrupoPermiso` anidado, múltiples grupos por usuario) y privilegios del rol `Dueño` (`idRol = 7`).
* **`VER-01` y `MAIL-01`:** token JWT HS256 + OTP de 6 dígitos para confirmación de email y generación HTML UTF-8 / respaldo demo de `MailService`.

---

## 3. Las 15 Preguntas Clásicas del Tribunal (y cómo responderlas con solvencia)

1. **«¿Por qué elegiste una arquitectura SPA + API REST en N-Capas en lugar de un monolito PHP tradicional con vistas mezcladas?»**
   > *Respuesta:* Por el principio de **Separación de Responsabilidades (*Separation of Concerns*)** y escalabilidad. Al desacoplar la presentación en Vue.js 3 de la lógica de negocio en PHP Slim, el frontend solo maneja estado visual reactivo, mientras que la API REST centraliza las reglas de negocio, la seguridad JWT y el acceso a datos por PDO. Si mañana queremos sumar una app móvil nativa (incluso tenemos la base con Capacitor), consume exactamente los mismos `115` endpoints REST sin reescribir el backend.

2. **«¿Cómo prevenís la Inyección SQL (SQLi) y el robo de sesiones en U-Tell?»**
   > *Respuesta:* En tres niveles:
   > 1) **Acceso a Datos:** La única capa que toca MySQL es `Repositories`, y el `100%` de las consultas usan **PDO Prepared Statements** (`$this->db->prepare()` con parámetros nombrados `:id`), separando el árbol sintáctico SQL de los datos ingresados.
   > 2) **Contraseñas:** Jamás se guardan en texto plano; se hashean con **Bcrypt (`password_hash` con `PASSWORD_BCRYPT`)** y se validan con `password_verify`.
   > 3) **Sesiones y Autorización:** Tokens **JWT firmados con HMAC-SHA256 (`JWTService`)** verificados en cada ruta protegida por `AuthMiddleware`, sumado a la validación de permisos RBAC en `SeguridadService`.

3. **«¿Por qué en tu base de datos las publicaciones y los usuarios no se borran con `DELETE FROM` cuando un usuario elimina su cuenta o un moderador baja un post?»**
   > *Respuesta:* Porque aplicamos **Baja Lógica (*Soft Delete*)** mediante `estadoCuenta = 'inactivo'` en `usuarios` y `estado = 'eliminado'` en `publicaciones`. Si hiciéramos un borrado físico (`DELETE`), destruiríamos la integridad referencial histórica, alteraríamos los promedios estadísticos del Tablero Ejecutivo BI y perderíamos la evidencia forense en `log_auditoria`.

4. **«¿Cómo resolviste en la Iteración 2 el requisito de que un usuario pueda borrar un mensaje privado sin que se le borre al otro participante?»**
   > *Respuesta:* Como el mensaje es un único registro compartido entre emisor y receptor en la tabla `mensajedirecto`, implementé **banderas de visibilidad unilateral** (`ocultoEmisor` y `ocultoReceptor`). Cuando un usuario ejecuta `DELETE /mensajes/{id}/visibilidad` («Eliminar para mí»), `MensajeRepository::ocultarMensaje()` evalúa si el actor es emisor o receptor y activa únicamente su flag (`ocultoEmisor = 1` o `ocultoReceptor = 1`). Así el mensaje desaparece de su chat pero se preserva intacto para el interlocutor y para auditoría.

5. **«¿Qué es la regla del Vínculo Habilitante en el Caso de Uso 12 (Enviar Mensaje)?»**
   > *Respuesta:* Es una regla de privacidad para evitar spam sin perder el propósito de orientación vocacional. `AmistadRepository::verificarVinculoHabilitante()` autoriza el envío de un mensaje privado solo en dos casos: **a)** si entre ambos usuarios existe una amistad en estado `aceptada` (CU11), o **b)** si la conversación involucra un perfil de **Postulante** consultando a un perfil académico validado. Si no se cumple, devuelve `HTTP 403` y la interfaz ofrece enviar la solicitud de amistad con un clic.

6. **«¿Cuál es la diferencia entre Prevención, Minimización y Contingencia en tu matriz de Gestión de Riesgos?»**
   > *Respuesta:*
   > * **Prevención** actúa *antes* de que el riesgo ocurra para **reducir su Probabilidad** (ej. exigir rol verificado `Estudiante`/`Docente` y correo confirmado para calificar una institución).
   > * **Minimización (Mitigación)** busca **reducir el Impacto** si falla la prevención (ej. moderación comunitaria y filtros).
   > * **Contingencia** es el plan reactivo que se ejecuta **después de que el riesgo ocurrió** (ej. baja lógica del post apócrifo y degradación de rol desde Moderación, dejando rastro en `log_auditoria`).

7. **«Explicame cómo cumple tu sistema el Punto T06 de Auditoría (Trazabilidad, Login-Logout y Reportes).»**
   > *Respuesta:*
   > 1) **Trazabilidad de transformaciones:** Cuando un administrador o moderador cambia el rol de un usuario (`PUT /usuarios/{id}/rol`), actualiza grupos, modifica permisos o modera un post, `SeguridadRepository` / `AuditoriaRepository` consulta primero el estado actual en BD, lo serializa en JSON en **`valorOriginal`**, ejecuta el cambio y guarda el nuevo JSON en **`valorNuevo`** junto con `idUsuario` actor, `fechaHora` e `ip`.
   > 2) **Login-Logout:** Tanto `POST /login` (exitoso o fallido) como `POST /logout` registran el evento en `log_auditoria`.
   > 3) **Reporte:** En `/moderacion` (pestaña *Auditoría T06*) se visualiza la bitácora filtrada con comparativa *Antes → Después* y botones de **exportación CSV y PDF**.

8. **«¿Cómo aporta valor para la toma de decisiones tu Tablero de Reportes (Punto A02)?»**
   > *Respuesta:* Es un **Tablero Ejecutivo de Inteligencia de Negocios (BI)** con **Drill-Down en 3 niveles**, **semaforización automática** y **exportación CSV/PDF**:
   > * **Nivel 1 (Macro):** Cruza todas las universidades activas, calcula el índice global y asigna semáforo (`VERDE ≥ 4.5`, `AMARILLO ≥ 3.5`, `ROJO < 3.5`) comparando Rigor Académico, Clima e Infraestructura con Chart.js.
   > * **Nivel 2 (Meso):** Al hacer clic en una universidad, desglosa sus **Sedes y Carreras** para detectar qué carrera puntual tracciona hacia arriba o abajo el promedio.
   > * **Nivel 3 (Micro):** Al hacer clic en una carrera, muestra las **reseñas granulares** que justifican ese puntaje, permitiendo decisiones basadas en evidencia trazable y exportables a **CSV o PDF con los gráficos incluidos**.

9. **«¿Por qué elegiste la política de resguardo GFS con `--single-transaction` y hash `SHA-256` en el Punto T07?»**
   > *Respuesta:* Porque todas las tablas usan **InnoDB**. El volcado con `--single-transaction` toma una instantánea consistente sin bloquear lecturas ni escrituras de usuarios conectados. Además, generamos una firma **`SHA-256`** sobre el `.sql`: antes de restaurar ante una contingencia, verificamos el hash para garantizar integridad y ausencia de adulteración. También implementamos la generación y descarga de Backup SQL + `SHA-256` en 1 clic dentro de `/moderacion`.

10. **«¿Cómo modelaste la herencia de Usuarios y de Publicaciones en la base de datos vs. en las clases PHP?»**
    > *Respuesta:* En la **Capa de Dominio (PHP)** tenemos herencia pura: `Usuario` extiende de `Persona`, `Experiencia` y `Consulta` extienden de `Publicacion`, y `Permiso`/`GrupoPermiso` extienden de `ComponenteSeguridad`. En **MySQL** aplicamos **Single Table Inheritance** sobre `publicaciones` discriminada por `tipoPublicacion` (`'Experiencia'` vs. `'Consulta'`). Esto evita `JOINs` costosos en el feed mezclado y simplifica las FK de `respuestas` y `favoritos`.

11. **«¿Cómo funciona el Patrón Composite en Seguridad (T02/T03) y cómo protegés al usuario principal del sistema?»**
    > *Respuesta:* Definimos la clase abstracta [`ComponenteSeguridad`](file:///c:/xampp/htdocs/utell/api/src/Models/ComponenteSeguridad.php), la hoja [`Permiso`](file:///c:/xampp/htdocs/utell/api/src/Models/Permiso.php) y el compuesto [`GrupoPermiso`](file:///c:/xampp/htdocs/utell/api/src/Models/GrupoPermiso.php), que soporta jerarquía padre-hijo mediante `idGrupoPadre` (con validación anti-ciclos en `SeguridadRepository`). Un mismo usuario puede pertenecer a **uno o varios grupos simultáneamente** mediante la tabla `detalle_grupo_permiso`, y el método recursivo `obtenerCodigosPermiso()` consolida los permisos efectivos sin duplicados. Además, existe el rol supremo **`Dueño`** (`idRol = 7`), bloqueado para que ningún Administrador o Moderador pueda modificarlo, quitarle su rol o eliminarlo.

12. **«¿Qué alcance tiene el ABM de datos y cómo se da de alta una universidad nueva?»**
    > *Respuesta:* Desde la pestaña **Catálogos ABM** en `/moderacion` existe ABM completo de **Universidades** (con contraseña institucional opcional), **Sedes**, **Carreras**, **Oferta Académica** y **Geografía** (Países, Provincias y Ciudades), todo auditado y sobre PDO. Además, en el registro público (`/register`), el **Paso 1** permite elegir **Cuenta Universidad** y en el **Paso 2** incluye la opción **«+ Registrar nueva universidad»** para que una institución pueda darse de alta directamente al crear su cuenta oficial.

13. **«¿Cómo implementaste la confirmación por correo electrónico al registrarse sin depender de servicios pagos que puedan fallar en la demo?»**
    > *Respuesta:* Al registrarse (`POST /auth/register`), `AuthService` guarda al usuario con `emailVerificado = 0`, genera un **código OTP numérico de 6 dígitos** (con vigencia de 24 h) y un **token JWT firmado**, y delega el envío a [`MailService`](file:///c:/xampp/htdocs/utell/api/src/Services/MailService.php). `MailService` utiliza sockets SMTP nativos con TLS/SSL cuando hay variables `SMTP_*` configuradas, y si no están definidas activa automáticamente un **modo demostración seguro** que devuelve el código/enlace sin bloquear el alta ni la evaluación. Si alguien intenta loguearse sin confirmar, la API responde `403` (`requiereVerificacion`) y `Login.vue` abre el modal de verificación o reenvío.

14. **«¿Qué diferencia hay entre las estrategias del Feed y los filtros agregados en el frontend?»**
    > *Respuesta:* Las estrategias ([`ParaTiFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/ParaTiFeedStrategy.php) y [`TuRedFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/TuRedFeedStrategy.php)) definen **cómo se selecciona y prioriza** el conjunto base de publicaciones en el backend (afinidad académica vs. red de amigos). Sobre esa base, el panel de **Filtros Avanzados** en [`Feed.vue`](file:///c:/xampp/htdocs/utell/app/src/views/Feed.vue) permite cruzar dinámicamente por **Universidad**, **Sede en cascada**, **Carrera** y criterio de ordenamiento (*Relevancia, Recientes, Más Likes, Más Comentarios, Mejor Puntaje*).

15. **«¿Por qué combinaste Caja Blanca y Caja Negra en el Punto T09 y qué verifica tu script `PruebasSoftwareUAI.php`?»**
    > *Respuesta:* Porque son técnicas complementarias: la **Caja Blanca** (Ruta Básica de McCabe sobre `PublicacionFactory::crear()`, `V(G) = 5`) garantiza que cada sentencia y rama lógica del código fue ejecutada; la **Caja Negra** (Partición Equivalente + AVL en `0, 1, 5, 6`) valida el comportamiento frente a fronteras de negocio sin mirar la implementación. Al ejecutar `php api/tests/PruebasSoftwareUAI.php`, se corren en segundos **14 pruebas reales** (`CB-01..05`, `CN-01..05`, `CMP-01..02`, `VER-01` y `MAIL-01`) con `14 / 14 PASS`.

---

## 4. Recorrido Sugerido para la Demo en Vivo (10 Minutos sin Fallos)

> [!IMPORTANT]
> **Antes de sentarte frente al tribunal:** Verificá que tus últimos cambios locales estén **commiteados, pusheados y desplegados** si vas a usar la URL en la nube (`https://utell.alwaysdata.net` / Vercel). Si preferís cero dependencia de internet o despliegue, corré **XAMPP + `npm run dev`** en local con la BD `u-tell` cargada (`01_schema.sql` + `02_seed.sql`, clave demo: `123456`).

1. **Paso 1 — Login, Recuperación de Clave y Registro Institucional (`/login` y `/register`):**
   * En `/login`, mostrá **«¿Olvidaste tu contraseña?»** (recuperación auditada).
   * Mostrá brevemente `/register`: opción **Comunidad vs. Cuenta Universidad**, **«+ Registrar nueva universidad»** y el **Paso 4** de confirmación de email (OTP + enlace JWT).
   * Iniciá sesión como Administrador (`admin@uai.edu.ar` / `123456`) o Dueño.
2. **Paso 2 — Iteración 1 (CORE IS): Feed, `Strategy`, Filtros y `Factory Method` (`/feed`):**
   * Alterná **«Para Ti»** vs. **«Tu Red»** (patrón `Strategy`).
   * Abrí **«Filtros»** para filtrar en cascada por Universidad → Sede → Carrera y ordenamiento.
   * Creá o abrí una **Experiencia** (3 puntajes `1..5` instanciados por `PublicacionFactory`) y visitá el muro de una universidad (`/universidad/1`).
3. **Paso 3 — Iteración 2 (CORE TD): Mensajería Privada (`CU12 / CU13`) (`/mensajes`):**
   * Explicá el **Vínculo Habilitante** (bloqueo `HTTP 403` anti-spam cuando no hay amistad ni consulta de Postulante).
   * Enviá un mensaje en vivo (`Enviado → Entregado → Leído`) y probá **«Eliminar para mí»** (`ocultoEmisor` / `ocultoReceptor`).
4. **Paso 4 — Tablero Ejecutivo BI con Drill-Down y Exportación (`/dashboard`):**
   * Mostrá el **Nivel 1** (KPIs globales, semáforo y gráficos Chart.js).
   * Bajá al **Nivel 2** (clic en una universidad → Sedes y Carreras) y al **Nivel 3** (clic en una carrera → reseñas granulares).
   * Mostrá los botones **Exportar CSV** y **Exportar PDF** (el PDF incluye las gráficas renderizadas).
5. **Paso 5 — Panel de Seguridad, RBAC Composite, ABM, Auditoría y Resguardo (`/moderacion` — 6 pestañas):**
   * **1. Publicaciones:** ocultá o reactivá un post (*Soft Delete*).
   * **2. Usuarios y Claves:** reset de clave, cambio de rol (protección del rol **Dueño**) y asignación de **múltiples grupos** a un usuario.
   * **3. Roles, Grupos y Permisos:** mostrá la jerarquía **Composite** (`idGrupoPadre`) y el modal de permisos atómicos.
   * **4. Catálogos ABM:** mostrá el ABM completo (Universidades con clave institucional, Sedes, Carreras, Oferta Académica, Geografía).
   * **5. Auditoría T06:** mostrá en vivo tus acciones recién hechas con **`valorOriginal → valorNuevo`**, fecha/hora e IP, y los botones **Exportar CSV / PDF**.
   * **6. Resguardo T07:** tocá **Generar y Descargar Backup SQL + SHA-256** para mostrar el `.sql` descargándose y el hash `SHA-256` en pantalla.
6. **Paso 6 — Cierre Técnico en Terminal (Punto T09):**
   * Ejecutá `php api/tests/PruebasSoftwareUAI.php` y mostrá **`14 / 14 CASOS DE PRUEBA EXITOSOS (100% PASS)`**.
