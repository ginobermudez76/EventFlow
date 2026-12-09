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

Requisitos: Docker Compose, Git y pnpm/npm para operaciones locales opcionales.

1. Copia las plantillas locales:

   ```bash
   cp .env.example .env
   cp backend/.env.example backend/.env
   cp frontend/.env.example frontend/.env
   ```

   En `backend/.env`, configura las credenciales locales de los dos roles PostgreSQL (`DB_USERNAME=eventflow_app`, `DB_PASSWORD=eventflow_app`, `DB_MIGRATOR_USERNAME=eventflow_migrator`, `DB_MIGRATOR_PASSWORD=eventflow_migrator`) y Redis (`REDIS_HOST=redis`, `CACHE_STORE=redis`, `RATE_LIMIT_STORE=redis_rate_limit`) para coincidir con Compose, y genera `APP_KEY` con Artisan.

2. Instala dependencias, genera la clave y levanta servicios:

   ```bash
   docker compose run --rm backend composer install
   docker compose run --rm backend php artisan key:generate
   docker compose run --rm frontend npm install --package-lock=false
   docker compose up -d --build
   ```

   Si estás actualizando un volumen `postgres_data` previo antes de la separación de roles, ejecuta una vez el aprovisionamiento idempotente sobre el contenedor en marcha:

   ```bash
   docker compose exec -T postgres sh /docker-entrypoint-initdb.d/01-init-roles.sh
   ```

3. Crea el esquema (con el rol de migraciones) y datos de demostración (con el rol runtime bajo RLS):

   ```bash
   docker compose exec backend php artisan migrate --database=pgsql_migrations
   docker compose exec backend php artisan db:seed
   ```

   La base de Compose queda expuesta en `127.0.0.1:5433` para evitar conflictos con PostgreSQL que ya esté usando el puerto `5432` del host. Redis se ejecuta únicamente en la red interna de Compose sin exponer puerto al host. Backend, worker y frontend se conectan por la red interna de Compose.

   Composer y npm guardan sus dependencias en volúmenes Docker nombrados; así se instalan para Linux dentro del contenedor y no se mezclan con dependencias del host.

   El seeder idempotente crea `owner@eventflow.test` y `participante@eventflow.test`; la contraseña local por defecto es `ChangeMe123!` y puede cambiarse con `EVENTFLOW_DEMO_PASSWORD`. No reutilices esas credenciales en entornos compartidos.

4. Abre:
   - Frontend: `http://localhost:5173`
   - API: `http://localhost:8000/api/v1/health`
   - Laravel health: `http://localhost:8000/up`

Para revisar el correo de desarrollo, usa `MAIL_MAILER=log` y consulta el log Laravel. El worker de Compose procesa notificaciones con la cola PostgreSQL (`database`).

Este Compose es para desarrollo y demostración local, no una topología de producción. No ejecuta migraciones automáticamente al iniciar el servidor.

## Verificación de pruebas (PostgreSQL RLS + Redis)

```bash
docker compose exec backend php vendor/bin/pint --test
docker compose exec backend php artisan test
```
