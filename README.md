# EventFlow

EventFlow es una SPA con API REST para que organizaciones publiquen eventos, administren cupos y gestionen reservas y asistencia. Es un monolito modular multitenant: las organizaciones comparten plataforma y datos físicos, con aislamiento lógico, permisos aplicados en el backend y PostgreSQL Row-Level Security (RLS) como segunda barrera.

## Propósito y alcance

El caso académico implementado cubre un flujo transaccional demostrable: crear una organización, publicar un evento, solicitar o cancelar una reserva, validar capacidad concurrente y registrar asistencia. El alcance aprobado también incluye lista de espera con promoción manual, QR de check-in de un solo uso, notificaciones asíncronas, PostgreSQL RLS con roles separados y Redis privado para rate limiting distribuido y caché selectiva. Pagos/reembolsos, reservas temporales, roles globales de superadministración, archivos y operación cloud productiva quedan fuera.

## Dominio

- Organizaciones, usuarios y membresías con roles `owner`, `admin`, `operator` y `participant`.
- Eventos públicos y privados con fechas, modalidad, capacidad y configuración de lista de espera.
- Reservas confirmadas, canceladas o en espera; bloqueo transaccional evita sobreventa.
- Promoción manual FIFO, auditoría de acciones y avisos en aplicación/correo.
- Asistencia registrada por personal autorizado o mediante QR de un solo uso.

## Arquitectura

- Backend: PHP 8.5 y Laravel 13, organizado como monolito modular.
- API REST: JSON, JWT de acceso y refresh token rotativo en cookie HttpOnly.
- Persistencia: PostgreSQL 16 como fuente de verdad, con aislamiento en aplicación, políticas RLS (`FORCE ROW LEVEL SECURITY`) y separación entre rol de migraciones (`eventflow_migrator`) y rol runtime (`eventflow_app`, sin `SUPERUSER` ni `BYPASSRLS`).
- Protección y caché: Redis privado para rate limiting distribuido (claves con HMAC sin PII/secretos, fail-closed `503` en rutas sensibles) y caché selectiva no autoritativa para catálogo público y resumen de organización; no guarda contraseñas ni tokens. Las colas y sesiones permanecen en PostgreSQL (`database`).
- Frontend: SPA React, TypeScript y Vite, conectada a API real (sin fallback mock).
- Entorno local: Docker Compose con PostgreSQL, Redis (solo red interna, sin puerto publicado al host), backend, worker Laravel Queue y frontend.

## Documentación

- [ADRs](Docs/ADRs/)
- [Aclaración de alcance de ADR-006](Docs/ADR-006_ACLARAMIENTO.md)
- [ADR-007 — Aislamiento multitenant y RLS](Docs/ADRs/ADR-007.md)
- [ADR-016 — Redis para protección de API y caché selectiva](Docs/ADRs/ADR-016.md)
- [Contrato OpenAPI](Docs/api/openapi.yaml)
- [Guía detallada del frontend](Docs/FRONTEND_MOCKUPS_SPEC.md)
- [README de backend](backend/README.md)
- [README de frontend](frontend/README.md)

## Inicio rápido con Docker

### Requisitos

- Docker Desktop con Docker Compose v2 y virtualización habilitada.
- Git para clonar el repositorio.
- No hace falta instalar PHP, Composer, Node.js, PostgreSQL ni Redis en Windows: los servicios y dependencias de la aplicación se ejecutan dentro de Docker.

Abre PowerShell en la raíz del repositorio (`C:\Users\Gino\Proyectos\EventFlow`) y copia las plantillas:

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
if (!(Test-Path backend\.env)) { Copy-Item backend\.env.example backend\.env }
if (!(Test-Path frontend\.env)) { Copy-Item frontend\.env.example frontend\.env }
```

Los valores de ejemplo son solo para desarrollo local. Si cambias las credenciales, conserva coherencia entre `POSTGRES_ADMIN_*`, `DB_MIGRATOR_*` y `DB_*`. No publiques los archivos `.env` ni reutilices sus claves en un entorno compartido.

Instala las dependencias dentro de volúmenes Docker, genera la clave de Laravel y construye/inicia todos los servicios:

```powershell
docker compose run --rm backend composer install
docker compose run --rm frontend npm install --package-lock=false
docker compose run --rm backend php artisan key:generate
docker compose up -d --build
docker compose ps
```

Compose levanta PostgreSQL, Redis, backend, worker Laravel Queue y frontend. PostgreSQL se publica en `127.0.0.1:5433`; Redis solo escucha en la red interna de Docker. Los volúmenes nombrados conservan PostgreSQL y las dependencias entre reinicios.

### Migraciones y seeders

En una base nueva, Compose inicializa los roles de migración (`eventflow_migrator`) y runtime (`eventflow_app`) automáticamente. Si reutilizas un volumen PostgreSQL anterior a la separación de roles, ejecuta una vez el script idempotente:

```powershell
docker compose exec -T postgres sh /docker-entrypoint-initdb.d/01-init-roles.sh
```

Comprueba el estado, migra con el rol propietario y después siembra con el rol runtime bajo RLS:

```powershell
docker compose exec backend php artisan migrate:status --database=pgsql_migrations
docker compose exec backend php artisan migrate --database=pgsql_migrations
docker compose exec backend php artisan db:seed
```

`db:seed` ejecuta `DatabaseSeeder`, que llama a `EventFlowDemoSeeder`. También puedes ejecutar solo ese seeder con `docker compose exec backend php artisan db:seed --class="Database\Seeders\EventFlowDemoSeeder"`. Es idempotente para sus registros identificados: volver a ejecutarlo no debería duplicarlos, pero no sobrescribe cambios o contraseñas de cuentas que ya existían.

### Usuarios demo

En una base limpia, todas las cuentas de esta tabla usan la contraseña `ChangeMe123!`. Para una base nueva puedes cambiarla antes de sembrar mediante `EVENTFLOW_DEMO_PASSWORD` en `backend/.env`. Una segunda ejecución del seeder no cambia la contraseña de usuarios existentes.

| Organización | Correo | Rol | Uso |
| --- | --- | --- | --- |
| EventFlow Demo | `owner@eventflow.test` | Owner | Administrar el evento demo |
| EventFlow Demo | `participante@eventflow.test` | Participante global | Reservar y consultar su QR |
| Andina Tech | `owner@andina.test` | Owner | Administrar eventos y reservas |
| Andina Tech | `admin@andina.test` | Admin | Gestionar eventos y reservas |
| Andina Tech | `operator@andina.test` | Operator | Revisar asistencia y hacer check-in |
| Costa Norte Dev | `owner@costa.test` | Owner | Comparar aislamiento entre organizaciones |

El seeder crea tres eventos publicados: “Encuentro de comunidad EventFlow”, “Foro de Innovación Andina” y “Charlas Cloud Costa”. Las cuentas y contraseñas son exclusivamente para evaluación local; no las uses en un entorno público.

### URLs y operación diaria

- Frontend: [http://localhost:5173](http://localhost:5173)
- API: [http://localhost:8000/api/v1/health](http://localhost:8000/api/v1/health)
- Salud de Laravel: [http://localhost:8000/up](http://localhost:8000/up)
- Contrato de API: [Docs/api/openapi.yaml](Docs/api/openapi.yaml)

El correo local se escribe en el log (`MAIL_MAILER=log`). El worker procesa las notificaciones de la cola PostgreSQL:

```powershell
docker compose logs -f backend queue
```

Comandos habituales:

```powershell
docker compose up -d
docker compose ps
docker compose logs -f backend queue postgres redis
docker compose stop
docker compose down
```

`docker compose down` conserva los volúmenes y datos. `docker compose down --volumes` los elimina, incluyendo la base PostgreSQL y volúmenes de dependencias; úsalo solo cuando quieras borrar todo intencionalmente.

## Guía de evaluación

1. Inicia sesión con owner, admin, operator y participante; verifica que cada rol vea y pueda usar solo las funciones autorizadas.
2. Como owner/admin, crea o edita un evento, publícalo, revisa reservas, filtros, lista de espera, promoción manual y resumen de organización.
3. Como participante, navega el catálogo, reserva/cancela, consulta sus reservas y emite o renueva el QR.
4. Como operator, registra asistencia con QR o token manual. Comprueba que un QR ajeno, expirado, revocado o ya utilizado se rechace.
5. Intenta operar sobre Costa Norte con una cuenta de Andina. La API debe denegar acceso aunque se manipule el ID de organización; ocultar botones en el frontend no cuenta como autorización.
6. Comprueba que reservas concurrentes respeten la capacidad, que la lista de espera sea FIFO y que las notificaciones se procesen con el worker.
7. Comprueba rate limiting (`429` con `Retry-After`) y aislamiento de caché por organización/usuario. Las lecturas cacheadas de cupos son informativas: la escritura debe validar el estado actual en PostgreSQL.
8. Revisa que Redis no contenga contraseñas, tokens, cookies ni correos/IPs en claro y que login/refresh usen cookies/tokens según el diseño documentado.

## Pruebas automatizadas

Ejecuta las pruebas dentro de los contenedores para usar PostgreSQL RLS y Redis reales:

```powershell
docker compose exec backend php artisan test
docker compose exec backend php artisan test --filter=PostgresRlsTest
docker compose exec backend php artisan test --filter=RedisRateLimitAndCacheTest
docker compose exec backend php vendor/bin/pint --test
docker compose exec frontend npx vitest run
docker compose exec frontend npm run typecheck
docker compose exec frontend npm run build
```

Hay scripts k6 para carga/rate limiting en `backend/tests/k6/`. Si tienes k6 disponible, con la app y seeders levantados ejecútalos desde la raíz, por separado:

```powershell
k6 run backend/tests/k6/public-read.js
k6 run backend/tests/k6/rate-limit.js
```

Las pruebas de carga usan cuentas demo y consumen límites temporales; algunas emiten QR. Espera 60 segundos antes de repetirlas para que decaigan los contadores. `rate-limit.js` espera la contraseña demo predeterminada.

## Rollback de migraciones y seeders

Ejecuta las migraciones con `--database=pgsql_migrations`, nunca con el rol runtime:

```powershell
docker compose exec backend php artisan migrate:status --database=pgsql_migrations
docker compose exec backend php artisan migrate:rollback --database=pgsql_migrations --step=1
```

`--step=1` revierte la última migración aplicada; vuelve a aplicarla con `docker compose exec backend php artisan migrate --database=pgsql_migrations`. `--step=2` revierte las dos más recientes: en el esquema actual también elimina las columnas `organization_id` agregadas a tablas tenant-owned. Revisa `migrate:status` y respalda datos antes de revertir migraciones que eliminen columnas.

Para revertir todas las migraciones usa `docker compose exec backend php artisan migrate:reset --database=pgsql_migrations`. Para borrar todos los datos locales, recrear el esquema y dejarlo sembrado:

```powershell
docker compose exec backend php artisan migrate:fresh --database=pgsql_migrations
docker compose exec backend php artisan db:seed
```

Laravel no tiene un rollback nativo de seeders y `EventFlowDemoSeeder` no implementa una operación inversa que borre solo sus filas. Para eliminar todo dato demo/de evaluación sin conservar los datos actuales, usa `migrate:fresh` y omite `db:seed` si quieres una base vacía. No existe un comando seguro para retirar solo el seed manteniendo cualquier dato de evaluación agregado después.

## Compose y datos

Este Compose es para desarrollo y demostración local, no una topología de producción. No ejecuta migraciones automáticamente al iniciar el backend. Antes de usar una base con datos importantes, respáldala y no ejecutes `migrate:fresh`, `migrate:reset` ni `docker compose down --volumes`.
