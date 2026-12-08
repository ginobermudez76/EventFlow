# EventFlow Backend

Backend de EventFlow construido con PHP y Laravel, configurado para operar con PostgreSQL como fuente de verdad (según ADR-002, ADR-003, ADR-006 y ADR-015).

## Versiones de runtime y dependencias

| Componente | Requisito / Versión verificada |
| :--- | :--- |
| PHP | `^8.3` (verificado en `8.5.6`) |
| Extensiones PHP | `pdo_pgsql`, `pgsql`, `openssl`, `mbstring`, `ctype`, `json`, `tokenizer`, `xml`, `curl`, `zip`, `fileinfo` |
| Composer | `2.x` (verificado en `2.10.2`) |
| Laravel | `laravel/laravel v13.11.0` / `laravel/framework ^13.17` (`v13.45.0`) |
| PostgreSQL | `16` (verificado con `postgres:16-alpine`) |
| PHPUnit | `^12.5.12` (`12.5.47`) |

## Instalación desde un checkout limpio

1. Ir al directorio `backend/`:

```bash
cd backend
```

2. Instalar dependencias PHP:

```bash
composer install
```

3. Crear el archivo de entorno local a partir de la plantilla y generar la clave de aplicación:

```bash
cp .env.example .env
php artisan key:generate
```

4. Configurar la conexión a PostgreSQL en `.env` (sin versionar credenciales reales):

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1 # ejecución de Artisan directamente en el host
DB_PORT=5432
DB_DATABASE=eventflow
DB_USERNAME=eventflow
DB_PASSWORD=eventflow
```

Si no tienes PostgreSQL instalado localmente, puedes levantar una instancia con Docker:

Con Docker Compose del repositorio, usa `DB_HOST=postgres` dentro de `backend/.env`; la conexión de PostgreSQL queda publicada en el host como `127.0.0.1:5433`. Si ejecutas Artisan directamente en Windows contra esa base, usa `DB_HOST=127.0.0.1` y `DB_PORT=5433`.

Si no tienes PostgreSQL instalado localmente y no usas el Compose completo, puedes levantar una instancia con Docker:

```bash
docker run -d \
  --name eventflow-pg \
  -e POSTGRES_DB=eventflow \
  -e POSTGRES_USER=eventflow \
  -e POSTGRES_PASSWORD=eventflow \
  -p 5432:5432 \
  postgres:16-alpine
```

## Migraciones y verificación

Ejecutar las migraciones iniciales sobre la base PostgreSQL:

```bash
php artisan migrate
```

Consultar el estado de las migraciones:

```bash
php artisan migrate:status
```

## Ejecución local y pruebas

Levantar el servidor de desarrollo:

```bash
php artisan serve
```

El endpoint de salud integrado de Laravel queda disponible en `GET /up`.

Ejecutar la suite de pruebas:

```bash
php artisan test
```

## Autenticación JWT y contexto multitenant

- **Biblioteca JWT**: `firebase/php-jwt` (`^7.2`), elegida por su compatibilidad directa con PHP 8.3–8.5 y Laravel 13 sin acoplarse al ciclo de versiones del framework.
- **Emisión y validación**: `App\Services\Auth\JwtService` firma tokens HS256 con `iss`, `aud`, `sub`, `jti`, `type` (`access` | `refresh`), `iat` y `exp`, y registra cada `jti` en PostgreSQL (`jwt_tokens`) usando `JWT_TTL` para access tokens y `JWT_REFRESH_TTL` para refresh tokens.
- **Renovación y revocación**:
  - `POST /api/v1/auth/login` y `POST /api/v1/auth/register` entregan el access token en JSON y el refresh token solo en la cookie `HttpOnly` `eventflow_refresh`.
  - `POST /api/v1/auth/refresh` lee y rota la cookie, y devuelve un access token nuevo. Si se detecta reutilización de una cookie revocada, se revocan las sesiones activas del usuario.
  - `POST /api/v1/auth/logout` revoca ambos tokens y expira la cookie. La SPA no persiste tokens en `localStorage`.
- **Onboarding de organizaciones**: `POST /api/v1/organizations` permite a cualquier usuario autenticado crear una organización inicial y recibir automáticamente membresía `owner`.
- **Cliente SPA**: limpia el estado de sesión y la caché de React Query (`queryClient.clear()`) al cerrar sesión.
- **Aislamiento multitenant**: `App\Http\Middleware\ResolveTenantMembership` resuelve la organización únicamente desde las membresías activas del usuario autenticado en PostgreSQL y valida el rol requerido en el backend.

## Migraciones, datos de demostración y colas

Las migraciones son reversibles con `php artisan migrate:rollback`. Para datos locales, ejecutar `php artisan db:seed`; `EventFlowDemoSeeder` crea cuentas y una organización/evento de muestra de forma idempotente. Cambia la contraseña demo con `EVENTFLOW_DEMO_PASSWORD`.

Los avisos se despachan después del commit a la cola Laravel configurada por defecto en PostgreSQL (`QUEUE_CONNECTION=database`). En desarrollo debe estar activo `php artisan queue:work database --tries=3`; Docker Compose incorpora un servicio `queue` para ello. El correo usa `MAIL_MAILER=log` por defecto, así que puede inspeccionarse en el log local.
