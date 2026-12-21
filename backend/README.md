# EventFlow Backend

Backend de EventFlow construido con PHP 8.5 y Laravel 13, configurado para operar con PostgreSQL 16 (Row-Level Security con `FORCE ROW LEVEL SECURITY` y separación de roles) como única fuente de verdad transaccional y Redis 7 privado para *rate limiting* distribuido y caché selectiva (según `ADR-002`, `ADR-003`, `ADR-007`, `ADR-012`, `ADR-015`, `ADR-016`, `ADR-017`, `ADR-018` y `ADR-019`).

## Imagen Multi-Stage y Ejecución sin Privilegios (`ADR-018`)

El archivo [infrastructure/backend/Dockerfile](../infrastructure/backend/Dockerfile) construye el artefacto desde el contexto `./backend` (filtrado por [backend/.dockerignore](.dockerignore)):

- **Etapa `builder`:** compila `pdo_pgsql`, `pgsql`, `redis`, `pcntl`, `zip` y `mbstring` (OPcache está integrado en el núcleo de PHP 8.5) e instala dependencias con `composer install --no-dev --optimize-autoloader`.
- **Etapa `testing` (opcional):** incorpora paquetes `require-dev` (`phpunit`, `pint`, `faker`) únicamente cuando se invoca explícitamente con [compose.dev.yaml](../compose.dev.yaml).
- **Etapa `runtime` (por defecto, `217 MB` frente a `886 MB` previos):** basada en `php:8.5-fpm-alpine` con solo librerías dinámicas (`libpq`, `libzip`, `oniguruma`, `fcgi`), sin `composer` ni compiladores, ejecutando bajo `USER appuser` (`UID/GID 10001`). El código fuente queda en modo solo lectura (`root:appgroup`) y únicamente `storage/` y `bootstrap/cache/` permiten escritura.

## Roles de PostgreSQL y Aislamiento RLS (`ADR-007`)

| Rol / Variable en `.env` | Privilegios | Uso |
| :--- | :--- | :--- |
| `POSTGRES_USER` (`eventflow_admin`) | Bootstrap inicial del contenedor Postgres | Solo inicialización en `01-init-roles.sh`; **no** lo usa Laravel. |
| `DB_MIGRATOR_USERNAME` (`eventflow_migrator`) | Propietario del esquema `public` y tablas (`pgsql_migrations`) | Servicio efímero `migrate` (`php artisan migrate --force --database=pgsql_migrations`) y `migrate:rollback`. |
| `DB_USERNAME` (`eventflow_app`) | `NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS`; DML únicamente | Runtime PHP-FPM (`backend`), `queue:work`, `db:seed` y pruebas de integración. |

Las 7 tablas *tenant-owned* protegidas con `ENABLE` + `FORCE ROW LEVEL SECURITY` son `memberships`, `events`, `registrations`, `attendances`, `registration_qr_tokens`, `audit_logs` y `notifications`. `App\Services\Tenancy\PostgresRlsContext` fija `app.user_id` y `app.tenant_id` localmente por transacción (`set_config(..., true)`).

## Redis: Rate Limiting Distribuido y Caché Selectiva (`ADR-016` / `ADR-017`)

- **Aislamiento de red y persistencia:** Redis escucha únicamente dentro de `eventflow_internal` (`expose: ["6379"]`, sin `ports:` al host), con volumen nombrado `redis_data`, persistencia AOF (`--appendonly yes --appendfsync everysec`), tope `--maxmemory 128mb` y política `volatile-lru`.
- **Separación de bases lógicas:** `CACHE_STORE=redis` (DB `1`) para `EventFlowCache` y `RATE_LIMIT_STORE=redis_rate_limit` (DB `2`) para `ApiRateLimiter`.
- **Cero secretos o PII:** `SESSION_DRIVER=database` y `QUEUE_CONNECTION=database` permanecen en PostgreSQL. Las claves de limitación emplean HMAC con `RATE_LIMIT_HMAC_KEY`; las rutas sensibles aplican *fail-closed* (`503` + `Retry-After`) si Redis no responde.

## Operación en Docker Compose Endurecido (`compose.yaml`)

Desde la raíz del repositorio:

```bash
cp .env.example .env
docker compose up -d --build
```

Comandos útiles de administración e inspección interna (sin abrir puertos al host):

```bash
# Verificar usuario sin privilegios y estado de migraciones
docker compose exec backend whoami
docker compose exec backend php artisan migrate:status --database=pgsql_migrations

# Revertir el último lote de migraciones con el rol propietario
docker compose exec backend php artisan migrate:rollback --database=pgsql_migrations --step=1 --force

# Consultar PostgreSQL o Redis internamente desde la red aislada
docker compose exec postgres psql -U eventflow_admin -d eventflow -c "\du"
docker compose exec redis redis-cli ping
```

## Ejecución de Pruebas y Formato (PHPUnit + Pint)

Para ejecutar la suite completa de integración (44 pruebas / 439 aserciones sobre PostgreSQL RLS real y Redis real) usando la etapa `testing`:

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec backend composer install
docker compose -f compose.yaml -f compose.dev.yaml exec backend php vendor/bin/pint --test
docker compose -f compose.yaml -f compose.dev.yaml exec backend php artisan test
```

## Resolución de Errores Frecuentes

- **`permission denied for table ...` o `must be owner of table ...` al migrar:** pasa siempre `--database=pgsql_migrations` a los comandos `migrate*` para autenticar con `eventflow_migrator` en lugar de `eventflow_app`.
- **`new row violates row-level security policy`:** una consulta privada intentó operar fuera de `PostgresRlsContext::run(...)` o sobre otra organización.
- **`503 Service Unavailable` en login/refresh/QR/promoción:** comportamiento *fail-closed* esperado si `redis` está detenido; verifica `docker compose ps redis`.
