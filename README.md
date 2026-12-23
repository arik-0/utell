# U-Tell — Plataforma Universitaria

U-Tell es una plataforma web colaborativa para la comunidad universitaria donde postulantes, estudiantes, graduados, docentes e instituciones comparten experiencias calificadas, resuelven consultas académicas, se comunican por mensajería privada regulada y analizan indicadores institucionales mediante un Tablero Ejecutivo BI.

- **Aplicación web:** https://utell-zeta.vercel.app
- **API REST:** https://utell.alwaysdata.net

> *La versión exacta entregada y defendida en la Universidad Abierta Interamericana (Analista en Sistemas, calificación 10/10) se conserva congelada en el tag [`v2.5-final-10`](https://github.com/arik-0/utell/releases/tag/v2.5-final-10).*

---

## Arquitectura

Diseño cliente-servidor desacoplado en **5 capas** sin ORM:

1. **Presentación (`app/src/`):** SPA en **Vue 3** (`<script setup>`), **Pinia**, **Vue Router 4**, **Axios**, **Chart.js**, **jsPDF** y **Vite** (`13` vistas y componentes reutilizables).
2. **Enrutamiento y Seguridad (`api/src/rutas/`, `middleware/`):** **PHP 8+ / Slim 3** con `129` endpoints distribuidos en `11` módulos, validación **JWT HS256**, CORS por lista blanca, cabeceras defensivas (`nosniff`, `DENY`, `Referrer-Policy`) y `RateLimitService`.
3. **Aplicación y Patrones (`api/src/Services/`, `Factories/`, `Facades/`, `Strategies/`):** `15` Services y `6` patrones GoF aplicados a problemas concretos del dominio.
4. **Dominio POO (`api/src/Models/`):** `21` clases encapsuladas + `IObserverIdioma` con relaciones unidireccionales y jerarquía `Composite` RBAC.
5. **Acceso a Datos y Persistencia (`api/src/Repositories/`, `database/`):** `13` Repositories con sentencias preparadas **PDO** nativas sobre **MySQL/MariaDB InnoDB** (`23` tablas normalizadas en 3FN).

---

## Patrones GoF y Capacidades Técnicas

- **Patrones de diseño (6):**
  - *Creacionales:* `Singleton` (`db`, servicios) y `Factory Method` (`PublicacionFactory`).
  - *Estructurales:* `Facade` (`DashboardFacade`) y `Composite` (`ComponenteSeguridad` → `Permiso` / `GrupoPermiso` recursivo con detección de ciclos y TreeView en `GrupoTreeNode.vue`).
  - *Comportamiento:* `Strategy` (`IFeedStrategy`: *Para Ti* / *Tu Red*) y `Observer` (`IdiomaService` + `IObserverIdioma` para cambio dinámico de idioma desde MySQL).
- **Mensajería privada directa:** regla de *Vínculo Habilitante* anti-spam (`HTTP 403`), estado de lectura con timestamp (`fechaLectura`), badge global de no leídos y borrado unilateral («Eliminar para mí»).
- **Seguridad y cifrado:** **Bcrypt** para contraseñas, **AES-256-GCM** autenticado (`CryptoService`), protección jerárquica del rol propietario, verificación de correo con OTP de 6 dígitos + enlace JWT (`MailService`), y protección de datos personales (PII) en rutas públicas.
- **Auditoría y control de cambios:** bitácora en `log_auditoria` con filtros combinados, trazabilidad `valorOriginal → valorNuevo`, exportación CSV/PDF y recomposición de estados anteriores.
- **Resguardo y recuperación (GFS / 3-2-1):** volcados lógicos consistentes (`REPEATABLE READ`), catálogo físico en `api/storage/backups/{manual,diario,semanal,mensual}/` (`.sql`, `.sha256`, `.meta.json`, protegido por `.htaccess`), rotación automática CLI (`api/cron/backup_programado.php`), restauración en 1 clic o desde `.sql` externo con lexer propio (`dividirSentenciasSql()`), y validación `SHA-256`.
- **Integridad de base de datos (`DVH/DVV`):** verificación posicional horizontal y vertical sobre tablas críticas (`usuarios` y `publicaciones`), chequeo silencioso pre-login y auto-sincronización tras operaciones legítimas.
- **Business Intelligence y serialización:** Tablero Drill-Down en 3 niveles (Global → Universidad/Sedes/Carreras → Reseñas) con exportación nativa a **PDF** (`jsPDF` + `jspdf-autotable`) y CSV, además de serialización de excepciones e instantáneas de auditoría en **JSON** y **XML** (`DOMDocument`).

---

## Instalación Rápida

### Opción A — Instalador CLI
Con PHP 8+ (extensiones `pdo_mysql`, `openssl`, `dom`, `mbstring`) y MySQL disponibles:

```bash
php install.php
```

### Opción B — Configuración Manual
1. **Base de datos:** crear una base MySQL (`utf8mb4_unicode_ci`) e importar en orden `database/01_schema.sql` y `database/02_seed.sql`.
2. **Backend (`api/`):** copiar `api/src/config/db-config.example.php` a `api/src/config/db-config.php` (y opcionalmente configurar `api/.env` con las variables indicadas abajo). Ejecutar `composer install` dentro de `api/` si no está presente `vendor/`.
3. **Frontend (`app/`):** copiar `app/.env.example` a `app/.env` definiendo `VITE_API_URL`, luego ejecutar `npm install` y `npm run dev` (o `npm run build` para producción).

### Variables de entorno relevantes (Backend)
- `JWT_SECRET` — clave secreta HS256 para emisión/validación de tokens.
- `APP_CRYPTO_KEY` — clave simétrica para `CryptoService` (AES-256-GCM).
- `APP_OWNER_EMAIL` — correo del usuario que recibirá inicialmente el rol propietario al inicializar RBAC en una base nueva (si no se define, se asigna al primer Administrador).
- `ALLOWED_ORIGINS` — orígenes CORS permitidos separados por coma.
- `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`, `SMTP_FROM`, `SMTP_FROM_NAME`, `APP_URL` — configuración opcional de correo saliente (TLS/SSL).

---

## Pruebas Automatizadas

Desde la raíz del proyecto:

```bash
php api/tests/PruebasSoftwareUAI.php
```

Suite automatizada con **20 casos de prueba (`20 / 20 PASS`)** cubriendo Caja Blanca (McCabe `V(G) = 5` sobre `PublicacionFactory::crearEntidad()` y entidad `Mensaje`), Caja Negra (Partición Equivalente y Valores Límite `[1..5]`), jerarquía RBAC `Composite`, verificación JWT + OTP + `MailService`, `CryptoService` (AES-256-GCM + Bcrypt), patrón `Observer` multi-idioma, `DVH/DVV` posicional, serialización JSON/XML y catálogo físico / lexer SQL de backups.

---

## Estructura del Repositorio

```text
utell/
├── api/
│   ├── cron/backup_programado.php       # Respaldo periódico GFS (CLI-only)
│   ├── public/index.php                 # Front Controller Slim 3, CORS y cabeceras
│   ├── src/
│   │   ├── config/                      # Singleton PDO (db.php), helpers y ejemplo config
│   │   ├── middleware/                  # AuthMiddleware (JWT HS256)
│   │   ├── rutas/                       # 11 módulos REST (129 endpoints)
│   │   ├── Services/                    # 15 servicios de aplicación y seguridad
│   │   ├── Facades/                     # DashboardFacade (BI 3 niveles)
│   │   ├── Factories/                   # PublicacionFactory
│   │   ├── Strategies/                  # IFeedStrategy (Para Ti / Tu Red)
│   │   ├── Repositories/                # 13 repositorios PDO (incl. BackupRepository)
│   │   └── Models/                      # 21 entidades + IObserverIdioma (Composite RBAC)
│   ├── storage/                         # Directorios protegidos (.htaccess 403)
│   └── tests/PruebasSoftwareUAI.php     # Suite automatizada (20/20 PASS)
├── app/
│   ├── src/                             # SPA Vue 3 (views/, components/, store/, router.js)
│   ├── .env.example
│   └── package.json
├── database/
│   ├── 01_schema.sql                    # Esquema relacional (23 tablas en 3FN)
│   └── 02_seed.sql                      # Datos semilla iniciales
├── install.php                          # Instalador CLI automatizado
├── DOCUMENTACION.md                     # Resumen técnico de arquitectura
└── README.md
```
