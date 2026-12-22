# Guía de Estudio y Defensa Final — U-TELL (v2.4 — Diciembre 2026 — Defensa Trabajo de Diploma)

> [!TIP]
> **Cómo usar esta guía (actualizada a Carpeta v2.5 — TDD):** Está pensada para una charla de **5 a 10 minutos** con el **Ing. Pablo Audoglio** (Localización Roca), enfocada en **CORE 2 (Mensajería), Seguridad, Patrones GoF y Arquitectura desacoplada**. Tiene: **1) Guion cronometrado (7–9 min)**, **2) Arquitectura y desacoplamiento de `Usuario`**, **3) Los 6 Patrones GoF**, **4) Machete UML + Pruebas `T09` (`19/19 PASS`)**, **5) Las 16 preguntas clásicas** y **6) Recorrido Demo en vivo**.

---

## 1. Guion para tu Exposición Oral (5 a 10 minutos — Foco en Seguridad y Patrones)

### Minuto 0 a 1 — El Problema, Alcance y Despliegue Real (`G00`–`G02`)
* **Qué decir:**
  * *"Buenas tardes. Mi proyecto es **U-Tell (UT)**, una plataforma para que futuros ingresantes vean experiencias reales y hagan consultas sobre carreras y facultades, arrancando por Rosario y alrededores."*
  * **Problema:** *"Hoy elegir carrera depende de folletos o comentarios sueltos sin verificar, lo que genera desorientación en el primer año."*
  * **Alcance y despliegue:** *"Cubre las dos etapas: en **Ingeniería de Software (CU1–CU11)** el muro de Consultas y Experiencias calificadas más el Tablero BI; en **Trabajo de Diploma (CU12–CU13)** la mensajería privada con vínculo habilitante, lectura real y borrado unilateral. Corre en producción: front Vue 3 en Vercel, API PHP 8 en AlwaysData con MySQL InnoDB y deploy automático desde GitHub."*

### Minuto 1 a 3 — Arquitectura N-Capas, Desacoplamiento y Métricas (`T01`, `G05`)
* **Arquitectura sin ORM:**
  * *"Separé el sistema en 5 capas: **SPA Vue 3** (`13` vistas y `5` componentes) por HTTPS/JSON contra una **API REST en PHP 8 + Slim 3** (`125` endpoints en `11` módulos + `AuthMiddleware`) → **Negocio** (`14` Services, `PublicacionFactory`, `DashboardFacade`, `Strategies`) → **Dominio POO** (`21` entidades + `IObserverIdioma`) → **Persistencia** (`13` Repositories con **PDO Prepared Statements, sin ORM**) → **MySQL InnoDB (`23` tablas en 3FN)**."*
* **Desacoplamiento (respuesta directa a la observación de clase dios / efecto telaraña):**
  * *"En la Capa de Dominio, `Usuario` hereda de `Persona` y solo referencia `Credencial`, `Ciudad` y `Rol`. No mantiene colecciones hacia `Publicacion`, `Mensaje`, `Amistad` ni `log_auditoria`, evitando el efecto telaraña; y la persistencia administrativa se separó en `SeguridadRepository`, `BackupRepository` y `ModeracionRepository` para mantener alta cohesión."*
* **Métricas y Riesgos (en 20 segundos):**
  * *"En estimación dio **`131.32 UCP` (`420 horas hombre`)** sobre `13` Casos de Uso y `4` actores. En Riesgos fijé la línea base en **`ER >= 9`**, quedando 4 riesgos críticos (SQLi/endpoints `ER=15`, falsa identidad académica `ER=12`, desfase de esquema `ER=12` y spam `ER=9`) con planes de prevención, mitigación y contingencia."*

### Minuto 3 a 6 — Módulo de Seguridad Integral (`T02`, `T03`, `T04`, `T06`, `T07`, `T08`)
* **1. Autenticación y Sesiones (`T02`):**
  * *"Login tradicional y con Google OAuth emitiendo **JWT firmado con HMAC-SHA256** (`JWTService`) cuya clave proviene exclusivamente de variables de entorno / `api/.env` / `db-config.php` (cero secretos hardcodeados). `AuthMiddleware` valida el token en cada ruta protegida y las contraseñas se almacenan con **Bcrypt** (`password_hash`)."*
* **2. Cifrado Simétrico Autenticado (`T03`):**
  * *"[`CryptoService`](file:///c:/xampp/htdocs/utell/api/src/Services/CryptoService.php) (Singleton) aplica **AES-256-GCM** con prefijo `enc:v1:`, IV aleatorio de 12 bytes y authentication tag de 16 bytes para datos sensibles, detectando cualquier manipulación del ciphertext."*
* **3. Autorización RBAC con Patrón Composite (`T04`):**
  * *"[`ComponenteSeguridad`](file:///c:/xampp/htdocs/utell/api/src/Models/ComponenteSeguridad.php) unifica hojas atómicas ([`Permiso`](file:///c:/xampp/htdocs/utell/api/src/Models/Permiso.php)) y compuestos ([`GrupoPermiso`](file:///c:/xampp/htdocs/utell/api/src/Models/GrupoPermiso.php) con `idGrupoPadre` recursivo, detección de ciclos por `spl_object_id` y asignación de múltiples grupos en `detalle_grupo_permiso`). Se valida en backend con `SeguridadService::tienePermiso()`, se renderiza como árbol recursivo (`GrupoTreeNode.vue`) en Moderación y protege al rol supremo **`Dueño`** (`idRol = 7`)."*
* **4. Auditoría T06a/T06b, Backup/Restore/Cron T07 e Integridad DVH/DVV T08:**
  * *"En `log_auditoria` quedan `LOGIN`, `LOGOUT`, `LOGIN_INSTITUCION` y cada cambio administrativo con **`valorOriginal -> valorNuevo`**, y se puede revertir el registro desde la UI (`recomponerDesdeAuditoria()`). Para resguardo (`T07`) tenemos exportación SQL (`REPEATABLE READ` + `SHA-256`), **restauración en vivo desde archivo `.sql`** (`POST /moderacion/backup/restaurar`, validando hash y con modo recuperación si se vació la BD) y script CLI periódico **GFS** (`api/cron/backup_programado.php`, `7/4/12`, bloqueado por web). Por último, `IntegridadService` (`T08`) mantiene **DVH y DVV posicionales** con auto-sync ante escrituras normales."*

### Minuto 6 a 8 — Los 6 Patrones GoF y Diferenciadores Carpeta Modelo
* *"Apliqué **6 patrones GoF** (2 por cada categoría clásica):"*
  1. **Creacionales:** `Singleton` (`db`, `MailService`, `DashboardFacade`, `CryptoService`, `IdiomaService`, `IntegridadService`, `SerializacionService`) + `Factory Method` (`PublicacionFactory::crearEntidad()`).
  2. **Estructurales:** `Composite` (`ComponenteSeguridad` / `Permiso` / `GrupoPermiso`) + `Facade` (`DashboardFacade` para los 3 niveles BI).
  3. **Comportamiento:** `Strategy` (`IFeedStrategy` → `ParaTiFeedStrategy` vs. `TuRedFeedStrategy`) + `Observer` (`IdiomaService` + `IObserverIdioma` para **Multi-idioma dinámico T05** desde BD sin archivos estáticos).
* *"Y como cumplimiento integral de Carpeta Modelo 2020.1 sumé también **Instalador CLI** (`install.php`, A01), **Exportación PDF** en Tablero y Auditoría (A02), **Serialización JSON/XML** (`SerializacionService`, A03) y **Ayuda en Línea** (`HelpModal.vue`, D02)."*

### Minuto 8 a 10 — Cierre con Demo y Pruebas (`T09`)
* Mostrar en vivo: Feed (`Strategy`), `/mensajes` (`Vínculo Habilitante` + `Eliminar para mí`), `/dashboard` (`Drill-Down` + PDF), `/moderacion` (`Composite TreeView`, `Auditoría`, `Backup`, `Integridad DVH/DVV`) y ejecutar en consola `php api/tests/PruebasSoftwareUAI.php` → **`19 / 19 CASOS DE PRUEBA EXITOSOS (100% PASS)`**.

---

## 2. Arquitectura y Desacoplamiento (`T01` + Observación del Profesor)

### Mapa Real de Capas (`v2.4`)

```text
[1. Presentación — Frontend SPA]   Vue 3 + Pinia + Vue Router + Axios + Chart.js (Vercel)
                                   13 vistas en app/src/views/ + 5 componentes (HelpModal, GrupoTreeNode...)
               │  HTTPS / JSON + Bearer JWT
               ▼
[2. Exposición / Controladores]    PHP 8 + Slim 3 — 129 endpoints en 11 módulos (api/src/rutas/*.php + index.php)
                                   + AuthMiddleware (verifica JWT HMAC-SHA256)
               │
               ▼
[3. Negocio / Aplicación]          15 Services (api/src/Services/) + PublicacionFactory
                                   + DashboardFacade + Strategies (IFeedStrategy)
               │
               ▼
[4. Dominio (POO Pura)]            21 clases de entidad + IObserverIdioma (api/src/Models/)
                                   Encapsulamiento, herencia, Composite RBAC, sin SQL adentro
               │
               ▼
[5. Acceso a Datos / Persistencia] 13 Repositories (api/src/Repositories/) + db::getInstance()
                                   100% PDO nativo con Prepared Statements (sin ORM de terceros)
               │
               ▼
[Base de Datos]                    MySQL InnoDB — 23 tablas en 3FN (database/01_schema.sql — AlwaysData)
```

### Cómo defender el desacoplamiento de `Usuario` y la diferencia entre Clases vs. DER
* **En OO ([`Usuario.php`](file:///c:/xampp/htdocs/utell/api/src/Models/Usuario.php)):** `Usuario extends Persona` y conoce **únicamente** `Credencial`, `Ciudad` y `Rol` (más los escalares DTO `idCiudad`, `idUniversidad`, `idCarrera`). **No** tiene arrays de `Publicacion`, `Mensaje`, `Amistad` ni `Auditoria`. Las navegaciones inversas van desde los agregados (`Publicacion` conoce a su `$autor`, `Mensaje` conoce emisor/receptor, o vía `UsuarioRepository`/`PublicacionRepository`).
* **En el DER (`database/01_schema.sql`):** Las claves foráneas que apuntan a `usuarios(idUsuario)` en `publicaciones`, `respuestas`, `amigos`, `mensajedirecto`, `inscripciones`, `detalle_grupo_permiso` y `log_auditoria` son **integridad referencial relacional obligatoria en 3FN**, no acoplamiento de clases OO.
* **Repositorios cohesionados:** Lo que antes estaba concentrado en `SeguridadRepository` ahora está repartido en [`SeguridadRepository.php`](file:///c:/xampp/htdocs/utell/api/src/Repositories/SeguridadRepository.php) (RBAC/roles/grupos/permisos), [`ModeracionRepository.php`](file:///c:/xampp/htdocs/utell/api/src/Repositories/ModeracionRepository.php) (moderación de posts y ABM administrativo de usuarios) y [`BackupRepository.php`](file:///c:/xampp/htdocs/utell/api/src/Repositories/BackupRepository.php) (exportación SQL + SHA-256).

---

## 3. Los 6 Patrones GoF Explicados en 30 Segundos Cada Uno

| Categoría | Patrón | Clases reales en U-Tell | Qué problema resuelve y cómo funciona |
|---|---|---|---|
| **Creacional** | **Singleton** | [`db`](file:///c:/xampp/htdocs/utell/api/src/config/db.php), [`MailService`](file:///c:/xampp/htdocs/utell/api/src/Services/MailService.php), [`DashboardFacade`](file:///c:/xampp/htdocs/utell/api/src/Facades/DashboardFacade.php), [`CryptoService`](file:///c:/xampp/htdocs/utell/api/src/Services/CryptoService.php), [`IdiomaService`](file:///c:/xampp/htdocs/utell/api/src/Services/IdiomaService.php), [`IntegridadService`](file:///c:/xampp/htdocs/utell/api/src/Services/IntegridadService.php), [`SerializacionService`](file:///c:/xampp/htdocs/utell/api/src/Services/SerializacionService.php) | Garantiza una única instancia compartida (ej. una sola conexión PDO por request en `db::getInstance()`, con constructor privado, `__clone` bloqueado y reintento ante límites `1040`/`1203`). |
| **Creacional** | **Factory Method** | [`PublicacionFactory`](file:///c:/xampp/htdocs/utell/api/src/Factories/PublicacionFactory.php) → [`Experiencia`](file:///c:/xampp/htdocs/utell/api/src/Models/Experiencia.php) / [`Consulta`](file:///c:/xampp/htdocs/utell/api/src/Models/Consulta.php) (hijas de [`Publicacion`](file:///c:/xampp/htdocs/utell/api/src/Models/Publicacion.php)) | Desacopla `PublicacionService` de la instanciación polimórfica. `crearEntidad()` valida invariantes (`idUsuario > 0`, título o texto no vacíos) y crea `Experiencia` (acotando 3 puntajes a `[1.0..5.0]`) o `Consulta` (`resuelta = false`). |
| **Estructural** | **Composite** | [`ComponenteSeguridad`](file:///c:/xampp/htdocs/utell/api/src/Models/ComponenteSeguridad.php) → [`Permiso`](file:///c:/xampp/htdocs/utell/api/src/Models/Permiso.php) (Leaf) + [`GrupoPermiso`](file:///c:/xampp/htdocs/utell/api/src/Models/GrupoPermiso.php) (Composite) | Trata uniformemente permisos atómicos y grupos jerárquicos anidados (`idGrupoPadre`). `tienePermiso()` y `obtenerCodigosPermiso()` recorren el árbol recursivamente con guarda `$visitados` por `spl_object_id` anti-ciclos. |
| **Estructural** | **Facade** | [`DashboardFacade`](file:///c:/xampp/htdocs/utell/api/src/Facades/DashboardFacade.php) | Oculta la complejidad del Tablero BI y sus consultas cruzadas en `DashboardRepository` + `AuditoriaRepository`, exponiendo 4 operaciones simples: `autenticarAcceso()`, `obtenerPanoramaGlobal()`, `obtenerDesgloseUniversidad()` y `obtenerDetalleCarrera()`. |
| **Comportamiento** | **Strategy** | [`IFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/IFeedStrategy.php) → [`ParaTiFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/ParaTiFeedStrategy.php) y [`TuRedFeedStrategy`](file:///c:/xampp/htdocs/utell/api/src/Strategies/TuRedFeedStrategy.php) | Permite intercambiar dinámicamente el algoritmo del feed (afinidad académica vs. publicaciones de amigos) sin llenar `PublicacionService` de condicionales ni violar Abierto/Cerrado (OCP). |
| **Comportamiento** | **Observer** | [`IdiomaService`](file:///c:/xampp/htdocs/utell/api/src/Services/IdiomaService.php) (Subject) + [`IObserverIdioma`](file:///c:/xampp/htdocs/utell/api/src/Models/IObserverIdioma.php) (Observer) | Cumple `T05`: ante `cambiarIdioma($codigo)`, carga las leyendas dinámicas desde `IdiomaRepository` (tablas `idiomas` e `idioma_leyendas`) y llama a `notificar()` ejecutando `actualizarIdioma()` en cada observador suscripto. |

---

## 4. Machete Conceptual: UML y Pruebas de Software (`T09`)

### A. Reglas de Oro de Audoglio en Diagramas UML
| Artefacto | Qué muestra | Qué mira el profesor al corregir |
|---|---|---|
| **Diagrama de Actividad** | Flujo de negocio paso a paso. | Siempre con **calles (*swimlanes*)** separando Usuario, SPA, API/Servicios y BD. |
| **Diagrama de Transición de Estados** | Ciclo de vida de **una entidad** (`Mensaje`: *Enviado → Entregado → Leído → Oculto*). | Flechas = eventos; incluir notas con reglas de negocio (ej. flag unilateral). |
| **Diagrama de Casos de Uso** | Actores vs. funcionalidades de valor. | Usar *"Buscar en el sistema"*, nunca *"Buscar en la BD"*. **`<<include>>`** apunta al caso incluido obligatorio; **`<<extend>>`** apunta desde la extensión hacia el caso base. |
| **Dominio Actualizado** | Clases conceptuales y asociaciones. | **Prohibido** poner métodos o FKs (`idUniversidad`) como atributo; se dibuja la asociación con multiplicidad. El módulo de seguridad modela bien `Composite`. |
| **Clases de Diseño** | Clases OO reales de código. | Lleva visibilidad (`-`, `#`, `+`), atributos, métodos, herencias, `Services`, `Factories`, `Facades`, `Strategies` y `Repositories`. **`Usuario` desacoplado.** |
| **Robustez (ICONIX)** | Puente Análisis → Diseño. | `Actor → Boundary (.vue) → Control (Ruta/Service) → Entity (Modelo)`. Nunca `Actor ↔ Entity`. |
| **DER (Entidad-Relación)** | Modelo físico relacional MySQL. | `23` tablas en 3FN con PK, FK, cardinalidades completas y tablas asociativas (`detalle_grupo_permiso`, `grupos_permiso_permisos`, `oferta_academica`, `inscripciones`). |

### B. Pruebas `T09`: Caja Blanca, Caja Negra y Suite Ejecutable (`20 / 20 PASS`)

#### 1. Caja Blanca — Ruta Básica de McCabe sobre [`PublicacionFactory`](file:///c:/xampp/htdocs/utell/api/src/Factories/PublicacionFactory.php)
* **Grafo de Flujo de Control (CFG) de `PublicacionFactory::crearEntidad()`:** `N = 10` nodos, `E = 13` aristas, `P = 4` nodos predicado (`idUsuario <= 0`, `empty($texto)`, `empty($titulo)`, `$tipo === 'Experiencia'`).
* **Complejidad Ciclomática `V(G)` (3 fórmulas coincidentes):**
  1. `V(G) = E - N + 2 = 13 - 10 + 2 = 5`
  2. `V(G) = P + 1 = 4 + 1 = 5`
  3. `V(G) = 4 regiones cerradas + 1 externa = 5`
* **Las 5 rutas linealmente independientes verificadas en código (`CB-01` a `CB-05`):**
  * `CB-01`: `idUsuario <= 0` → `InvalidArgumentException`.
  * `CB-02`: `idUsuario > 0`, `titulo` y `texto` vacíos → `InvalidArgumentException`.
  * `CB-03`: `tipo = 'Consulta'`, texto válido → instancia `Consulta` con `resuelta = false`.
  * `CB-04`: `tipo = 'Experiencia'`, texto válido → instancia `Experiencia` con 3 puntajes.
  * `CB-05`: `empty(texto) = true` pero `empty(titulo) = false` → cubre la 5.ª rama del cortocircuito `&&` permitiendo crear publicación solo con título.

#### 2. Caja Negra — Partición Equivalente (PE) y Valores Límite (AVL)
Sobre los 3 puntajes de `Experiencia` (dominio válido `[1..5]`):
* `CN-01` (`AVL mín - 1`): `(0, -2, 0)` → acotados automáticamente a `1.0`.
* `CN-02` (`AVL mín exacto`): `(1, 1, 1)` → `1.0`.
* `CN-03` (`PE nominal válida`): `(4, 5, 4)` → `4.0 / 5.0 / 4.0`.
* `CN-04` (`AVL máx exacto`): `(5, 5, 5)` → `5.0`.
* `CN-05` (`AVL máx + 1`): `(6, 10, 99)` → acotados automáticamente a `5.0`.

#### 3. Cobertura Completa de [`api/tests/PruebasSoftwareUAI.php`](file:///c:/xampp/htdocs/utell/api/tests/PruebasSoftwareUAI.php) (`19 / 19 PASS`)
Además de `CB-01..CB-05` y `CN-01..CN-05` (`10` casos), la suite valida **9 casos adicionales**:
* `CB-06`: Instanciación de `Mensaje` (Iteración 2) en estado inicial `'Enviado'`.
* `CMP-01` y `CMP-02`: Árbol recursivo `Composite` con múltiples grupos + subgrupo anidado + protección/privilegios del rol `Dueño` (`idRol = 7`).
* `VER-01` y `MAIL-01`: Token JWT HS256 de confirmación de email + OTP de 6 dígitos + plantilla HTML UTF-8 en `MailService`.
* `T03-01`: Cifrado/descifrado simétrico **AES-256-GCM**, rechazo de ciphertext adulterado y hash **Bcrypt**.
* `T05-01`: Patrón GoF **Observer** en `IdiomaService` notificando dinámicamente a `IObserverIdioma`.
* `T08-01`: **DVH y DVV posicionales** detectando permutación de caracteres (`Arik` vs `rAik`), intercambio de columnas y alteración vertical de filas.
* `A03-01`: **Serialización** de excepciones en disco en JSON y XML (`DOMDocument`).

---

## 5. Las 16 Preguntas Clásicas del Tribunal (y cómo responderlas)

1. **«Tu profesor te marcó antes que `Usuario` estaba vinculado a demasiadas clases ("efecto telaraña"). ¿Cómo lo resolviste?»**
   > *Respuesta:* En [`Usuario.php`](file:///c:/xampp/htdocs/utell/api/src/Models/Usuario.php) reduje sus dependencias directas estrictamente a su herencia (`Persona`) y composición esencial (`Credencial`, `Ciudad`, `Rol`), usando IDs escalares DTO para institución/carrera. Las colecciones de publicaciones, mensajes, amistades o logs ya no cuelgan de `Usuario`, sino de sus propios agregados y repositorios (`PublicacionRepository`, `MensajeRepository`, `AmistadRepository`, `AuditoriaRepository`). Además, dividí `SeguridadRepository` en `SeguridadRepository`, `ModeracionRepository` y `BackupRepository`.

2. **«¿Pero en el DER siguen apuntando muchas tablas a `usuarios`?»**
   > *Respuesta:* Sí, porque en un modelo relacional normalizado en 3FN toda acción auditable o contenido de autor debe guardar la **FK (`idUsuario`) para garantizar integridad referencial** en MySQL (`ON DELETE/UPDATE`). Lo que había que evitar era trasladar esas flechas como acoplamiento bidireccional en memoria dentro de la clase OO `Usuario`, y eso quedó desacoplado.

3. **«¿Por qué elegiste SPA + API REST en N-Capas en lugar de un monolito tradicional?»**
   > *Respuesta:* Por Separación de Responsabilidades y reutilización. El frontend Vue 3 maneja solo estado reactivo y vistas; los `125` endpoints REST centralizan reglas en los `14` Services, seguridad JWT + RBAC y persistencia en los `13` Repositories. Cualquier cliente nuevo (web o móvil) consume la misma API sin duplicar lógica de negocio.

4. **«¿Cómo prevenís Inyección SQL, robo de sesiones y exposición de secretos?»**
   > *Respuesta:* Primero, `100%` de las consultas en `Repositories` usan **PDO Prepared Statements** (`prepare()` + parámetros nombrados, sin ORM ni concatenación). Segundo, las contraseñas usan **Bcrypt** (`password_hash`/`password_verify`) y los datos sensibles soportan **AES-256-GCM** (`CryptoService`). Tercero, las sesiones usan **JWT HMAC-SHA256** validados por `AuthMiddleware`, y [`JWTService`](file:///c:/xampp/htdocs/utell/api/src/Services/JWTService.php) junto a `CryptoService` exigen `JWT_SECRET` y `APP_CRYPTO_KEY` desde entorno/`.env`/`db-config.php` sin ninguna clave hardcodeada en el repositorio.

5. **«¿Por qué no hacen `DELETE FROM` físico al borrar un usuario o publicación?»**
   > *Respuesta:* Aplicamos **Baja Lógica (*Soft Delete*)** con `estadoCuenta = 'inactivo'` en `usuarios` y `estado = 'eliminado'` en `publicaciones`. Un borrado físico rompería la integridad histórica, sesgaría los promedios del Tablero BI (que filtra `COALESCE(p.estado, 'activo') = 'activo'`) y destruiría evidencia de `log_auditoria`.

6. **«¿Cómo funciona el "Eliminar para mí" en Mensajería Privada (Iteración 2)?»**
   > *Respuesta:* Como el mensaje es una fila única en `mensajedirecto`, agregamos dos banderas booleanas unilaterales: `ocultoEmisor` y `ocultoReceptor`. Al eliminar para sí, `MensajeRepository::ocultarMensaje()` identifica si quien llama es emisor o receptor y activa únicamente su bandera, dejando el historial intacto para el otro participante y para auditoría, y refresca el hilo al instante. Además, al abrir el chat se actualiza `fechaLectura = NOW()`, que se muestra como `Leído DD/MM HH:mm` en la burbuja enviada; el polling cada 6 s mantiene la bandeja viva y `App.vue` expone el badge global de no leídos (`GET /mensajes/no-leidos`).

7. **«¿Qué valida el Vínculo Habilitante en `CU12` (Enviar Mensaje)?»**
   > *Respuesta:* `AmistadRepository::verificarVinculoHabilitante()` solo habilita el chat si existe amistad en estado `aceptada` (CU11) o si interviene un **Postulante** consultando a un perfil académico validado. Si no, responde `HTTP 403` anti-spam y la UI ofrece enviar solicitud de amistad. En la demo en vivo se puede probar directo desde el botón **Mensaje** en perfiles no-amigos (`Profile.vue`) o desde la pestaña **Comunidad** dentro de *Nueva Conversación* en `MensajesView.vue`.

8. **«¿Cómo aplicaste exactamente el Patrón Composite en Seguridad (`T04`)?»**
   > *Respuesta:* [`ComponenteSeguridad`](file:///c:/xampp/htdocs/utell/api/src/Models/ComponenteSeguridad.php) define `tienePermiso()` y `obtenerCodigosPermiso()`. [`Permiso`](file:///c:/xampp/htdocs/utell/api/src/Models/Permiso.php) es la hoja atómica y [`GrupoPermiso`](file:///c:/xampp/htdocs/utell/api/src/Models/GrupoPermiso.php) es el compuesto que agrupa permisos y subgrupos mediante `idGrupoPadre` (tabla `grupos_permiso`), con control anti-ciclos (`spl_object_id`) tanto en el modelo como en `SeguridadRepository`. Un usuario puede tener múltiples grupos en `detalle_grupo_permiso`, las rutas protegidas validan permisos reales vía `SeguridadService::tienePermiso()`, la UI dibuja el árbol recursivo en [`GrupoTreeNode.vue`](file:///c:/xampp/htdocs/utell/app/src/components/GrupoTreeNode.vue) y el rol **`Dueño`** (`idRol = 7`) está protegido contra modificaciones de terceros.

9. **«Explicame Auditoría y Control de Cambios (`T06a` y `T06b`).»**
   > *Respuesta:* `AuditoriaRepository` registra operaciones críticas (`LOGIN`, `LOGOUT`, cambios de rol, permisos, moderación y recálculo de integridad) con usuario, fecha/hora e IP. Antes de mutar una entidad crítica serializa su estado en **`valorOriginal`**, aplica el cambio y guarda **`valorNuevo`**. Desde Moderación se filtran logs, se exportan a CSV/PDF y se puede ejecutar **recomposición de estado** (`AuditoriaRepository::recomponerDesdeAuditoria()`).

10. **«¿Cómo calculan los Dígitos Verificadores (`T08`) y qué detectan?»**
    > *Respuesta:* [`IntegridadService`](file:///c:/xampp/htdocs/utell/api/src/Services/IntegridadService.php) separa **DVH (horizontal, por fila)** y **DVV (vertical, por tabla)** sobre `usuarios` y `publicaciones`. Para el **DVH** multiplica el índice posicional de cada atributo (`$idxAttr + 1`) por la suma ponderada de cada byte y su posición (`ord($c) * ($pos + 1)`), lo concatena con `peso:campo=base64(valor)` y aplica **SHA-256** (guardado en la columna `dvh`). Para el **DVV** concatena todos los DVH ordenados por PK junto con el total de registros y aplica **SHA-256** (guardado en `digitos_verificadores_verticales`). Así detecta tanto **alteraciones o permutaciones** dentro de una fila (`Arik` vs. `rAik` o intercambio de columnas, validado en `T08-01`) como **altas o bajas externas** de filas enteras directo en MySQL. Una vez inicializado, `sincronizarTablaSiInicializada()` recalcula automáticamente ante escrituras normales desde la app para evitar falsos positivos; `Login.vue` ejecuta el chequeo silencioso pre-login (`GET /seguridad/integridad`), y **Moderación → Respaldos** incluye la tarjeta visual **T08** para verificar y recalcular en un clic.

11. **«¿Por qué Multi-idioma (`T05`) usa el Patrón Observer en vez de un JSON estático en Vue?»**
    > *Respuesta:* Carpeta Modelo pide cambio dinámico desde el sistema sin acoplar leyendas estáticas. En backend [`IdiomaService`](file:///c:/xampp/htdocs/utell/api/src/Services/IdiomaService.php) es el `Subject` que consulta las tablas `idiomas` e `idioma_leyendas` (donde el admin puede crear nuevos idiomas y textos en caliente) y notifica a los [`IObserverIdioma`](file:///c:/xampp/htdocs/utell/api/src/Models/IObserverIdioma.php), reflejándose reactivamente en el store `idioma.js` del frontend.

12. **«¿Cómo resuelve `T07` el Catálogo de Backups, la Restauración y el Respaldo Periódico?»**
    > *Respuesta:* En [`BackupRepository`](file:///c:/xampp/htdocs/utell/api/src/Repositories/BackupRepository.php) se gestionan tanto el **catálogo** como los **archivos físicos** (`.sql`, `.sha256` y `.meta.json`) bajo `api/storage/backups/{manual,diario,semanal,mensual}/` (bloqueados por `.htaccess` 403): **1) Generación** (`GET /moderacion/backup/exportar`): dump consistente (`REPEATABLE READ`) con firma **`SHA-256`**, guardado físico en `manual/` (rotando los 15 más recientes) + descarga local y registro `BACKUP_SISTEMA`. **2) Catálogo en UI**: lista cada archivo verificando en tiempo real `SHA-256 Íntegro` vs. `Firma Alterada`, permitiendo **Restaurar** en 1 clic (`POST /moderacion/backup/catalogo/restaurar`), **Descargar `.sql`** y **Eliminar** archivo físico (`DELETE /moderacion/backup/catalogo/{tier}/{archivo}`). **3) Restauración externa** (`POST /moderacion/backup/restaurar`): parsea el `.sql` carácter a carácter (`dividirSentenciasSql()`), valida `SHA-256` con `hash_equals`, bloquea comandos peligrosos, reactiva `FOREIGN_KEY_CHECKS = 1` en `finally` y permite recuperar aunque `usuarios` esté vacío si el JWT pertenece a Dueño (`7`) o Admin (`1`). **4) Periódico GFS**: [`api/cron/backup_programado.php`](file:///c:/xampp/htdocs/utell/api/cron/backup_programado.php) corre solo por CLI/Cron (AlwaysData Scheduled Tasks, `403` por web) rotando **`7` diarios / `4` semanales / `12` mensuales**.

13. **«¿Cómo aporta valor a la toma de decisiones el Tablero BI (`A02`)?»**
    > *Respuesta:* [`DashboardFacade`](file:///c:/xampp/htdocs/utell/api/src/Facades/DashboardFacade.php) implementa **Drill-Down en 3 niveles**: Macro (ranking de universidades y semáforo `VERDE >= 4.5`, `AMARILLO >= 3.5`, `ROJO < 3.5`), Meso (desglose por Sedes y Carreras) y Micro (reseñas concretas y respuestas que explican el puntaje), filtrando publicaciones activas y permitiendo exportar el reporte completo a **PDF** y **CSV**.

14. **«¿Por qué usaron Single Table Inheritance en `publicaciones` pero herencia en clases PHP?»**
    > *Respuesta:* En PHP mantenemos polimorfismo real (`Publicacion` abstracta → `Experiencia` y `Consulta` instanciadas por `PublicacionFactory`). En MySQL usamos Single Table Inheritance discriminada por `tipoPublicacion` para evitar `JOINs` costosos al mezclar ambos tipos en el feed y simplificar las FK de `respuestas` y `favoritos`.

15. **«¿Cuál es la diferencia entre las Estrategias del Feed y los Filtros del Frontend?»**
    > *Respuesta:* `ParaTiFeedStrategy` y `TuRedFeedStrategy` (`IFeedStrategy`) definen **la fuente y ordenamiento base** de publicaciones en el backend (afinidad vs. red de amigos). Sobre esa colección, `Feed.vue` aplica filtros combinados en cascada (Universidad → Sede → Carrera → orden).

16. **«¿Cómo garantizan los tests de `T09` que probaron tanto el código interno como las fronteras de negocio?»**
    > *Respuesta:* Combinando **Caja Blanca** (McCabe `V(G) = 5` cubriendo todas las ramas de `PublicacionFactory::crearEntidad()`, incluida la 5.ª rama solo-título `CB-05`) con **Caja Negra** (Partición Equivalente y Valores Límite `0, 1, 4/5/4, 5, 6`), además de pruebas automatizadas sobre `Mensaje`, `Composite` RBAC, `JWT + OTP`, `AES-256-GCM`, `Observer`, `DVH/DVV` y `Serialización JSON/XML` en [`PruebasSoftwareUAI.php`](file:///c:/xampp/htdocs/utell/api/tests/PruebasSoftwareUAI.php) (**`20 / 20 PASS`**).

---

## 6. Recorrido Demo en Vivo (5–8 Minutos sin Fallos)

> [!IMPORTANT]
> **Antes de empezar:** Abrí dos pestañas listas: **1)** la app en producción (Vercel / AlwaysData) logueada o en `/login`, y **2)** una terminal en `c:\xampp\htdocs\utell` lista para correr `c:\xampp\php\php.exe api/tests/PruebasSoftwareUAI.php`. (En local, respaldo con XAMPP + `npm run dev` por si falla internet).

1. **Login, Chequeo Silencioso DVH/DVV y Multi-idioma (`/login`, barra lateral, `HelpModal.vue`):**
   * Al abrir `/login`, `Login.vue` consulta silenciosamente `GET /seguridad/integridad` (`T08`): solo muestra banner de alerta si hay `409` / `integro === false`.
   * Mostrá brevemente el selector de idioma (`Observer` T05) y el modal de **Ayuda en Línea** (`D02` — [`HelpModal.vue`](file:///c:/xampp/htdocs/utell/app/src/components/HelpModal.vue)).
   * Entrá como `Dueño` (`arikayelin@gmail.com`) o `Administrador` explicando JWT HS256 (sin secretos en código) + Bcrypt + AES-256-GCM.
2. **Mensajería Privada Directa — Foco TDD CORE 2 (`/mensajes` y `Profile.vue`):**
   * Mostrá el badge global de no leídos en la barra lateral (`GET /mensajes/no-leidos`), el polling de 6 s y un chat con **`Leído DD/MM HH:mm`** (`fechaLectura`).
   * Probá el **Vínculo Habilitante** (`CU12`) desde el botón **Mensaje** en un perfil no-amigo (`Profile.vue`) o desde la pestaña **Comunidad** de *Nueva Conversación*: `Postulante → Docente` pasa; dos no-amigos reciben `HTTP 403` anti-spam con acceso directo a solicitud de amistad (`CU11`).
   * Mostrá **«Eliminar para mí»** (`ocultoEmisor` / `ocultoReceptor`) con refresco inmediato del hilo sin afectar al otro participante.
3. **Panel de Seguridad, RBAC, Auditoría, Respaldos, T08 y A03 (`/moderacion`):**
   * **Roles, Grupos y Permisos:** mostrá el árbol recursivo **Composite** (`GrupoTreeNode.vue`) con `idGrupoPadre` y hojas atómicas.
   * **Usuarios y Claves / Publicaciones:** mostrálos rápido (Baja Lógica y protección de `Dueño`).
   * **Auditoría T06:** mostrá el `LOGIN` registrado y los cambios `valorOriginal -> valorNuevo` con opción de **recomposición** y exportación PDF/CSV.
   * **Respaldos (Backup → Vaciar/Alterar → Restore `.sql` + DVH/DVV + JSON/XML):** en una misma pestaña descargá el `.sql` (copiando su `SHA-256`), borrá datos o vaciá tablas **sin cerrar la sesión JWT**, volvé a subir ese `.sql` y restaurá en vivo (mencionando el cron GFS `api/cron/backup_programado.php`). Mostrá luego la tarjeta **DVH/DVV** en verde (`usuarios` y `publicaciones`) y la tarjeta de **Serialización JSON/XML** (`DOMDocument`).
4. **Tablero BI (`/dashboard`):**
   * Hacé un clic de **Nivel 1 → Nivel 2 → Nivel 3** (`DashboardFacade`) y señalá el botón **Exportar PDF**.
5. **Cierre Técnico en Terminal (`T09`):**
   * Corré `php api/tests/PruebasSoftwareUAI.php` y cerrá mostrando **`20 / 20 CASOS DE PRUEBA EXITOSOS (100% PASS)`**.
