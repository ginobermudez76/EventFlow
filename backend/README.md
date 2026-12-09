# EventFlow Backend

Backend de EventFlow construido con PHP y Laravel, configurado para operar con PostgreSQL (con Row-Level Security y separación de roles) como fuente de verdad y Redis privado para rate limiting distribuido y caché selectiva (según ADR-002, ADR-003, ADR-006, ADR-007, ADR-015 y ADR-016).

## Versiones de runtime y dependencias

| Componente | Requisito / Versión verificada |
| :--- | :--- |
| PHP | `^8.3` (verificado en `8.5.6`) |
| Extensiones PHP | `pdo_pgsql`, `pgsql`, `redis`, `openssl`, `mbstring`, `ctype`, `json`, `tokenizer`, `xml`, `curl`, `zip`, `fileinfo` |
| Composer | `2.x` (verificado en `2.10.2`) |
| Laravel | `laravel/laravel v13.11.0` / `laravel/framework ^13.17` (`v13.45.0`) |
| PostgreSQL | `16` (verificado con `postgres:16-alpine`) |
| Redis | `7` (verificado con `redis:7-alpine`, solo red interna) |
| PHPUnit | `^12.5.12` (`12.5.47`) |

## Roles de PostgreSQL y aislamiento RLS (ADR-007)

El esquema separa estrictamente el rol propietario que ejecuta migraciones del rol restringido con el que opera la aplicación:

| Rol / Variable | Privilegios | Uso |
| :--- | :--- | :--- |
| `POSTGRES_ADMIN_USER` | Bootstrap del contenedor Postgres | Solo inicialización en `init-roles.sh`; **no** lo usa Laravel. |
| `DB_MIGRATOR_USERNAME` (`eventflow_migrator`) | Propietario de esquema `public` y tablas; conexión `pgsql_migrations` | `php artisan migrate --database=pgsql_migrations` y `migrate:rollback`. |
| `DB_USERNAME` (`eventflow_app`) | `NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS`; DML únicamente | Runtime HTTP, `queue:work`, `db:seed` y pruebas. |

Las 7 tablas tenant-owned con `ENABLE` + `FORCE ROW LEVEL SECURITY` son `memberships`, `events`, `registrations`, `attendances`, `registration_qr_tokens`, `audit_logs` y `notifications`. `App\Services\Tenancy\PostgresRlsContext` aplica `set_config('app.user_id', ..., true)` y `set_config('app.tenant_id', ..., true)` de forma local a cada transacción (`SET LOCAL`), restaurando o revirtiendo el contexto al finalizar para evitar contaminación entre conexiones o jobs.

## Redis: rate limiting distribuido y caché selectiva (ADR-016)

- **Separación de responsabilidades**:
  - `CACHE_STORE=redis` (DB `1`) para caché explícita (`EventFlowCache`).
  - `RATE_LIMIT_STORE=redis_rate_limit` (DB `2`) para limitación de solicitudes (`ApiRateLimiter`).
  - `SESSION_DRIVER=database` y `QUEUE_CONNECTION=database` permanecen en PostgreSQL. Redis **no** almacena contraseñas, hashes, access tokens ni refresh tokens.
- **Límites diferenciados y fail-closed**:
  - `login`, `register`: por IP + HMAC(IP + email normalizado); nunca expone correos en claro en claves o logs.
  - `refresh`, `logout`, `registration_write`, `qr_issue`, `attendance_checkin`, `waitlist_promote`: devuelven `429` RFC 9457 con `Retry-After` al exceder el límite, y **fallan de forma segura (`503` + `Retry-After`)** si Redis no está disponible.
  - `public_read` (`GET /api/v1/events*`): degrada a un limitador local conservador (`RATE_LIMIT_PUBLIC_FALLBACK_STORE=file`, 15 req/min) si Redis cae.
- **Caché selectiva**:
  - Solo se cachean lecturas no sensibles: catálogo público (`GET /api/v1/events`, `GET /api/v1/events/{slug}`) y resumen agregado (`GET /api/v1/organizations/{organization}/summary`) con clave por tenant + HMAC(usuario) + versión de membresía/permisos.
  - La invalidación ocurre en `DB::afterCommit()`. La capacidad mostrada en caché es meramente informativa: `RegistrationService` relee y bloquea PostgreSQL en transacción antes de confirmar o promover cupos.

## Instalación y migraciones desde un checkout limpio

1. Ir al directorio `backend/`, instalar dependencias y generar `.env` y `APP_KEY`:

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

2. Aprovisionar roles PostgreSQL (en Compose se ejecuta automáticamente en DBs nuevas con `infrastructure/postgres/init-roles.sh`; en volúmenes existentes ejecutar `docker compose exec -T postgres sh /docker-entrypoint-initdb.d/01-init-roles.sh`):

```dotenv
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=eventflow
DB_USERNAME=eventflow_app
DB_PASSWORD=eventflow_app
DB_MIGRATOR_CONNECTION=pgsql_migrations
DB_MIGRATOR_USERNAME=eventflow_migrator
DB_MIGRATOR_PASSWORD=eventflow_migrator

CACHE_STORE=redis
EVENTFLOW_CACHE_STORE=redis
RATE_LIMIT_STORE=redis_rate_limit
RATE_LIMIT_PUBLIC_FALLBACK_STORE=file
RATE_LIMIT_HMAC_KEY=
SESSION_DRIVER=database
QUEUE_CONNECTION=database
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_CACHE_DB=1
REDIS_RATE_LIMIT_DB=2
```

3. Ejecutar migraciones con el rol de migraciones y sembrar datos demo con el rol runtime:

```bash
php artisan migrate --database=pgsql_migrations
php artisan migrate:status --database=pgsql_migrations
php artisan db:seed
```

Las migraciones de RLS son reversibles mediante `php artisan migrate:rollback --database=pgsql_migrations --step=2`.

## Ejecución local, colas y pruebas

```bash
php artisan serve
php artisan queue:work database --tries=3
php vendor/bin/pint --test
php artisan test
```

## Resolución de errores frecuentes

- **Error `permission denied for table ...` o `must be owner of table ...` al migrar**: asegúrate de pasar `--database=pgsql_migrations` a `php artisan migrate` / `migrate:rollback` para usar `DB_MIGRATOR_USERNAME`, nunca `eventflow_app`.
- **Error `new row violates row-level security policy`**: ocurre si una consulta privada intenta escribir o leer sin `PostgresRlsContext::run(...)` o intenta acceder a otro tenant. Verifica que el caso de uso establezca el contexto después de autenticar y autorizar la membresía.
- **Respuestas `503 Service Unavailable` en login/refresh/QR/promoción**: Redis (`rate_limit`) no está alcanzable; comprueba que el servicio `redis` esté `healthy` y que `REDIS_HOST` apunte a `redis` dentro de Compose (o `127.0.0.1` en CI/local).
- **Artisan desde el host Windows contra Compose**: Compose publica PostgreSQL en `127.0.0.1:5433`, mientras Redis permanece interno en Docker; ejecuta `php artisan test` dentro del contenedor `backend` (`docker compose exec backend php artisan test`) para validar ambos servicios reales.

## Autenticación JWT y contexto multitenant

- **Biblioteca JWT**: `firebase/php-jwt` (`^7.2`), elegida por su compatibilidad directa con PHP 8.3–8.5 y Laravel 13.
- **Emisión y validación**: `App\Services\Auth\JwtService` firma tokens HS256 con `iss`, `aud`, `sub`, `jti`, `type` (`access` | `refresh`), `iat` y `exp`, persistiendo cada `jti` en PostgreSQL (`jwt_tokens`).
- **Renovación y revocación**:
  - `POST /api/v1/auth/login` y `POST /api/v1/auth/register` entregan el access token en JSON y el refresh token solo en la cookie `HttpOnly` `eventflow_refresh`.
  - `POST /api/v1/auth/refresh` rota la cookie y revoca sesiones activas ante reutilización.
  - `POST /api/v1/auth/logout` revoca ambos tokens y expira la cookie.
