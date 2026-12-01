# Documentación Técnica de U-Tell

## 1. Visión General
U-Tell es una plataforma interactiva destinada a la comunidad universitaria. Conecta postulantes, estudiantes, graduados, docentes e instituciones educativas para realizar consultas académicas, compartir experiencias estructuradas sobre carreras y sedes, comunicarse mediante mensajería directa, administrar seguridad RBAC y analizar indicadores institucionales mediante un Tablero de Comando Ejecutivo BI.

El sistema implementa una arquitectura cliente-servidor desacoplada con separación estricta de responsabilidades en **N-Capas**.

---

## 2. Arquitectura del Sistema

### 2.1 Frontend (Aplicación Cliente — `/app`)
Desarrollado en **Vue 3** (`<script setup>`), **Pinia**, **Vue Router 4**, **Axios** y **Chart.js**, empaquetado con **Vite** (compilado disponible en `app/dist/`).

- **Enrutamiento (`src/router.js`):** Gestiona vistas públicas y protegidas con guardas por sesión y rol (Login, Registro comunitario e institucional, Feed con filtros avanzados, Detalle de Publicación, Creación de Consultas/Experiencias, Mensajería Directa, Red de Contactos, Perfil, Muros Institucionales, Tablero Ejecutivo BI y Panel de Seguridad/Moderación).
- **Gestión de Estado (`src/store/`):** Stores reactivos en Pinia para sesión/JWT (`auth.js`), notificaciones visuales (`toast.js`) y tema claro/oscuro (`theme.js`).
- **Cliente HTTP (`src/api.js`) y Utilidades (`src/utils.js`):** Instancia centralizada de Axios con `Authorization: Bearer <token>` y gestión de expiraciones `401`, junto a utilidades de exportación **CSV (UTF-8 BOM)** e informes **PDF imprimibles con gráficos Chart.js** (`exportToCsv`, `exportReportToPrintPdf`, `escapeHtml`).

### 2.2 Backend (API RESTful — `/api`)
Construido sobre **PHP 8+** y **Slim Framework 3** bajo arquitectura N-Capas (`115` endpoints REST en `10` módulos de rutas + healthcheck `/`):

- `public/index.php`: Front Controller, CORS, carga de modelos/servicios y registro modular de rutas.
- `src/middleware/AuthMiddleware.php`: Validación criptográfica HS256 de tokens JWT e inyección de identidad en el request.
- `src/rutas/`: Controladores HTTP livianos (`auth`, `usuarios`, `publicaciones`, `respuestas`, `instituciones`, `amistades`, `mensajes`, `dashboard`, `seguridad`, `upload`).
- `src/Services/`, `src/Facades/`, `src/Factories/`, `src/Strategies/`:
  - **10 Services** de reglas de negocio (`AuthService`, `UsuarioService`, `PublicacionService`, `RespuestaService`, `InstitucionService`, `AmistadService`, `MensajeService`, `SeguridadService`, `JWTService` y `MailService`).
  - **Patrones GoF:** `PublicacionFactory` (*Factory Method*), `db` y `MailService` (*Singleton*), `DashboardFacade` (*Facade*), `ComponenteSeguridad`/`Permiso`/`GrupoPermiso` (*Composite*) e `IFeedStrategy`/`ParaTiFeedStrategy`/`TuRedFeedStrategy` (*Strategy*).
- `src/Repositories/`: Acceso exclusivo a datos mediante PDO y *Prepared Statements*.
- `src/Models/`: Entidades del modelo de dominio (`Persona`, `Usuario`, `Publicacion`, `Experiencia`, `Consulta`, `Mensaje`, `Rol`, `ComponenteSeguridad`, `Permiso`, `GrupoPermiso`, etc.).

### 2.3 Base de Datos Relacional (`/database`)
Motor **MySQL / MariaDB** con codificación `utf8mb4` e integridad referencial InnoDB (`20` tablas):
- `database/01_schema.sql`: Definición del esquema completo (geografía `paises`/`provincias`/`ciudades`; seguridad RBAC compuesta `roles`/`permisos`/`grupos_permiso`/`grupos_permiso_permisos`/`detalle_grupo_permiso`; núcleo académico `universidades`/`sedes`/`carreras`/`oferta_academica`/`inscripciones`; publicaciones en tabla única `publicaciones` con `respuestas`/`favoritos`; grafo social `amigos`/`mensajedirecto`; y trazabilidad forense `log_auditoria`).
- `database/02_seed.sql`: Dataset calibrado para pruebas funcionales, analítica institucional y demostración (incluye las columnas y migraciones de verificación de email y jerarquía de grupos).

---

## 3. Flujos Principales y Patrones Aplicados

### 3.1 Autenticación, Registro Institucional y Confirmación de Email
1. En `Register.vue`, el usuario elige entre **Comunidad** o **Cuenta Universidad** (con posibilidad de dar de alta una nueva universidad vía `/instituciones`).
2. `AuthService` registra la cuenta con `emailVerificado = 0`, genera un código OTP de 6 dígitos y un token JWT firmado de verificación, y delega el envío a `MailService` (SMTP nativo TLS/SSL o modo demo seguro).
3. La confirmación se realiza mediante `POST /auth/verificar-email`, `POST /verificar-email` o `GET /verificar-email?token=...` (con soporte de reenvío).
4. En `POST /auth/login` (o `POST /login` / Google OAuth), `AuthService` verifica Bcrypt, valida que el email esté confirmado (respondiendo `403 requiereVerificacion` en caso contrario), registra el acceso en `log_auditoria` y emite el JWT.

### 3.2 Visualización, Filtros y Creación de Publicaciones (CORE 1)
1. `Feed.vue` consume los algoritmos `ParaTiFeedStrategy` / `TuRedFeedStrategy` a través de `PublicacionService` y aplica **filtros avanzados en cascada** (Universidad → Sede → Carrera y ordenamiento).
2. Al crear una publicación (`CreateConsulta.vue` / `CreateExperiencia.vue`), `PublicacionFactory::crear()` normaliza puntajes en `[1.0..5.0]` para `Experiencia` o inicializa `resuelta = false` para `Consulta`, persistiendo en `publicaciones`.

### 3.3 Mensajería Privada Directa (CORE 2)
1. `MensajeService` valida la regla de **Vínculo Habilitante** en `AmistadRepository::verificarVinculoHabilitante()` (amistad aceptada o consulta de postulante hacia perfil académico), retornando `HTTP 403` si no corresponde.
2. Gestiona la máquina de estados (`Enviado → Entregado → Leído`) y el borrado unilateral (`DELETE /mensajes/{id}/visibilidad`) mediante `ocultoEmisor` / `ocultoReceptor`.

### 3.4 Tablero de Comando Ejecutivo BI (Punto A02)
1. `DashboardFacade` encapsula el cruce de tablas en 3 niveles de **Drill-Down** (Panorama Global de Universidades → Sedes y Carreras → Evidencias granulares) con semáforos (`VERDE`, `AMARILLO`, `ROJO`).
2. `DashboardView.vue` renderiza gráficos Chart.js y habilita exportación directa a **CSV** y **PDF imprimible** con gráficas.

### 3.5 Seguridad RBAC, ABM, Auditoría Forense y Resguardo (T02, T03, T06, T07)
En `/moderacion` (`ModeracionView.vue`) se unifican **6 pestañas** operativas:
1. **Publicaciones:** baja lógica (`estado = 'eliminado'`) y reactivación.
2. **Usuarios y Claves:** cambio de rol (con protección del rol supremo **`Dueño`**, `idRol = 7`), reseteo de clave y asignación de **múltiples grupos** por usuario en `detalle_grupo_permiso`.
3. **Roles, Grupos y Permisos:** árbol `Composite` (`ComponenteSeguridad` ← `Permiso` / `GrupoPermiso` con jerarquía `idGrupoPadre` y validación anti-ciclos).
4. **Catálogos ABM:** alta, baja y modificación de Universidades (incluyendo contraseña institucional), Sedes, Carreras, Oferta Académica y Geografía.
5. **Auditoría T06:** bitácora en vivo con trazabilidad `valorOriginal → valorNuevo`, `LOGIN`/`LOGOUT`, usuario actor, IP y exportación a **CSV / PDF**.
6. **Resguardo T07:** generación y descarga en vivo de backup `.sql` completo junto con firma criptográfica **`SHA-256`**.

---

## 4. Pruebas Automatizadas (Punto T09)

El archivo [`api/tests/PruebasSoftwareUAI.php`](api/tests/PruebasSoftwareUAI.php) ejecuta **14 pruebas verificables** (`14 / 14 PASS`):
- **Caja Blanca (Ruta Básica de McCabe, `V(G) = 5`):** `CB-01` a `CB-05`.
- **Caja Negra (Partición Equivalente + Valores Límite):** `CN-01` a `CN-05`.
- **RBAC Composite y Rol Dueño:** `CMP-01` y `CMP-02`.
- **Verificación de Email (JWT + OTP) y `MailService`:** `VER-01` y `MAIL-01`.

---

## 5. Tecnologías Involucradas

- **Lenguajes:** JavaScript (ES2022+), HTML5, CSS3, PHP 8+, SQL.
- **Frameworks y Librerías:** Vue 3, Pinia, Vue Router 4, Chart.js, Axios, Slim Framework 3, `firebase/php-jwt`.
- **Herramientas:** Vite, Composer, npm, GitHub Actions.
- **Base de Datos:** MySQL / MariaDB (InnoDB, `utf8mb4`).
