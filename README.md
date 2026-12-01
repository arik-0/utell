# U-Tell - Plataforma Universitaria

U-Tell es una plataforma web interactiva para la comunidad universitaria donde postulantes, estudiantes, graduados, docentes e instituciones pueden compartir experiencias verificadas, resolver consultas académicas, comunicarse por mensajería directa, gestionar seguridad RBAC y analizar indicadores institucionales mediante un Tablero Ejecutivo BI.

## Arquitectura y Capacidades Principales

El proyecto sigue una arquitectura cliente-servidor desacoplada en **N-Capas**:
- **`app/`**: Frontend SPA desarrollado en **Vue 3** (`<script setup>`), **Pinia**, **Vue Router 4**, **Axios**, **Chart.js** y **Vite** (incluye compilado `app/dist/`).
- **`api/`**: Backend API RESTful en **PHP 8+ / Slim 3** estructurado en N-Capas (`rutas/`, `middleware/`, `Services/`, `Facades/`, `Factories/`, `Strategies/`, `Repositories/`, `Models/`, `config/`).
- **`database/`**: Scripts SQL unificados en MySQL/MariaDB (`utf8mb4`, motor InnoDB):
  - `database/01_schema.sql`: Esquema relacional completo (`20` tablas, claves foráneas, índices y restricciones de integridad).
  - `database/02_seed.sql`: Datos semilla calibrados (`8` universidades, `15` sedes, `10` carreras, `20` ofertas académicas, usuarios, roles/permisos, publicaciones e interacciones).

### Funcionalidades Destacadas
- **Publicaciones Polimórficas (`Factory Method`) y Feed (`Strategy`):** Distinción entre *Experiencia* (puntajes 1–5 en Clima, Infraestructura y Rigor Académico) y *Consulta* (`resuelta`), con estrategias `ParaTiFeedStrategy` / `TuRedFeedStrategy` y **filtros avanzados en cascada** (Universidad → Sede → Carrera + ordenamiento).
- **Mensajería Privada Directa:** Regla de *Vínculo Habilitante* anti-spam (`HTTP 403`), máquina de estados (`Enviado → Entregado → Leído`) y borrado unilateral («Eliminar para mí» con `ocultoEmisor` / `ocultoReceptor`).
- **Seguridad RBAC (`Composite`) y Gobernanza:** Jerarquía recursiva en [`ComponenteSeguridad`](api/src/Models/ComponenteSeguridad.php) / [`GrupoPermiso`](api/src/Models/GrupoPermiso.php) (`idGrupoPadre`) / [`Permiso`](api/src/Models/Permiso.php), asignación de **múltiples grupos por usuario** (`detalle_grupo_permiso`), protección del rol **`Dueño`**, confirmación de email (OTP 6 dígitos + enlace JWT vía `MailService.php`), y registro directo de **Cuenta Universidad** con alta institucional.
- **Tablero Ejecutivo BI (`DashboardFacade`) y Auditoría (`T06`):** Drill-Down en 3 niveles, semáforo institucional, gráficos Chart.js, trazabilidad `valorOriginal → valorNuevo` + `LOGIN`/`LOGOUT` en `log_auditoria`, y **exportación a CSV (UTF-8 BOM) y PDF imprimible**.
- **Resguardo (`T07`) y Catálogos ABM:** Generador de backup `.sql` + firma criptográfica `SHA-256` en `/moderacion` y ABM completo de Universidades, Sedes, Carreras, Oferta Académica y Geografía.

---

## Requisitos Previos

- **XAMPP** (o servidor con PHP >= 8.0 y MySQL 8.0+ / MariaDB 10.4+).
- **Node.js** (v18 o superior) y **npm** (para desarrollo o recompilación del frontend).
- **Composer** (opcional: `api/vendor/` ya se incluye listo para ejecutar en el entregable, o puede regenerarse con `composer install`).

---

## Instalación y Configuración

### 1. Base de Datos
1. Abrí phpMyAdmin o tu cliente MySQL preferido.
2. Creá una base de datos llamada `u-tell` con cotejamiento `utf8mb4_unicode_ci`.
3. Importá en orden:
   - `database/01_schema.sql` (estructura completa de tablas).
   - `database/02_seed.sql` (dataset inicial calibrado; contraseña de todas las cuentas demo: `123456`).
   - Alternativamente, desde consola podés ejecutar `php api/src/config/seed.php`.

### 2. Backend (API - PHP Slim 3)
1. El directorio `api/vendor/` ya viene incluido en el paquete; si necesitás reinstalar dependencias:
   ```bash
   cd api
   composer install
   ```
2. Asegurate de que Apache (XAMPP) esté corriendo sobre `htdocs/utell`. La API responderá en `http://localhost/utell/api/public`.

### 3. Frontend (Vue 3 + Vite)
1. Para entorno de desarrollo local, copiá `app/.env.example` a `app/.env` apuntando a `http://localhost/utell/api/public`.
2. Ejecutá:
   ```bash
   cd app
   npm install
   npm run dev
   ```
3. Abrí la URL provista por Vite (usualmente `http://localhost:5173`). Para producción, los archivos compilados se encuentran en `app/dist/` (`npm run build`).

---

## Credenciales Demo y Correo Electrónico (SMTP / Modo Demo)

- **Contraseña de cuentas de prueba (`02_seed.sql`):** `123456`
  - **Administrador:** `admin@uai.edu.ar`
  - **Moderador:** `moderador@uai.edu.ar`
  - **Cuenta Universidad (Institución):** `rectorado@uai.edu.ar`
  - **Estudiante:** `arikayelin@gmail.com`
- **Confirmación de Email (`MailService.php`):**
  - Soporta envío SMTP nativo sobre TLS/SSL configurando las variables de entorno `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`, `SMTP_FROM`, `SMTP_FROM_NAME` y `APP_URL` (o `api/src/config/mail-config.php`).
  - Cuando no hay credenciales SMTP definidas, activa automáticamente un **modo demostración seguro** que retorna el código OTP de 6 dígitos y el enlace de verificación sin interrumpir el flujo ni las evaluaciones.

---

## Pruebas Automatizadas (Punto T09)

Desde la raíz del proyecto ejecutá:

```bash
php api/tests/PruebasSoftwareUAI.php
```

La suite verifica **14 casos de prueba (`14 / 14 PASS`)**:
- **`CB-01` a `CB-05`:** Caja Blanca — Ruta Básica de McCabe (`V(G) = 5`, `N = 10`, `E = 13`, `P = 4`) sobre `PublicacionFactory::crear()` e instanciación inicial de `Mensaje`.
- **`CN-01` a `CN-05`:** Caja Negra — Partición Equivalente y Análisis de Valores Límite (`0, 1, 4..5, 5, 6`) en calificaciones de `Experiencia`.
- **`CMP-01` y `CMP-02`:** Resolución recursiva del patrón `Composite` RBAC (múltiples grupos, subgrupos y hojas `Permiso`) y privilegios del rol `Dueño`.
- **`VER-01` y `MAIL-01`:** Generación/validación JWT HS256 + OTP de 6 dígitos y plantilla HTML UTF-8 de `MailService`.

---

## Estructura de Directorios

```text
utell/
├── api/                         # Backend REST API (PHP 8 + Slim 3)
│   ├── public/                  # Front Controller (index.php), .htaccess y uploads/
│   ├── src/
│   │   ├── config/              # Conexión PDO Singleton (db.php), helpers HTTP y seed CLI
│   │   ├── middleware/          # Validación de tokens JWT (AuthMiddleware)
│   │   ├── rutas/               # Controladores HTTP por dominio (10 módulos, 115 endpoints)
│   │   ├── Services/            # Lógica de negocio (10 Services incl. JWTService y MailService)
│   │   ├── Facades/             # Orquestación BI (DashboardFacade)
│   │   ├── Factories/           # Creación polimórfica (PublicacionFactory)
│   │   ├── Strategies/          # Algoritmos de feed (IFeedStrategy, ParaTi, TuRed)
│   │   ├── Repositories/        # Persistencia PDO con sentencias preparadas
│   │   └── Models/              # Entidades de dominio (incl. Composite ComponenteSeguridad)
│   ├── tests/
│   │   └── PruebasSoftwareUAI.php  # Suite automatizada T09 (14/14 casos PASS)
│   └── vendor/                  # Dependencias PHP (Slim 3, firebase/php-jwt)
├── app/                         # Frontend SPA (Vue 3 + Pinia + Vite)
│   ├── dist/                    # Build productivo compilado
│   ├── public/                  # Activos estáticos públicos
│   ├── src/
│   │   ├── components/          # Componentes reutilizables
│   │   ├── views/               # Vistas (Feed, Mensajes, DashboardView, ModeracionView, etc.)
│   │   ├── store/               # Estado global reactivo (Pinia)
│   │   ├── utils.js             # Helpers, exportación CSV (UTF-8 BOM) y PDF imprimible
│   │   ├── api.js               # Cliente Axios e interceptores JWT
│   │   └── router.js            # Rutas y guardas de navegación por rol
│   ├── .env.example
│   └── package.json
├── database/
│   ├── 01_schema.sql            # Esquema relacional unificado (20 tablas)
│   └── 02_seed.sql              # Dataset inicial calibrado
├── docs/
│   └── Guia_Estudio_Final_UTell_Arik_Yelin.md
├── DOCUMENTACION.md             # Resumen técnico de arquitectura y flujos
└── README.md                    # Guía rápida de instalación y pruebas
```
