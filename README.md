# EventFlow

EventFlow es una SPA con API REST para que organizaciones publiquen eventos, administren cupos y gestionen reservas y asistencia. Es un monolito modular multitenant: las organizaciones comparten plataforma y datos físicos, con aislamiento lógico y permisos aplicados en el backend.

## Propósito y alcance

El caso académico implementado cubre un flujo transaccional demostrable: crear una organización, publicar un evento, solicitar o cancelar una reserva, validar capacidad concurrente y registrar asistencia. El alcance aprobado también contempla lista de espera con promoción manual, QR de check-in de un solo uso, notificaciones asíncronas, PostgreSQL RLS y Redis para protección de endpoints y caché selectiva. La implementación de RLS y Redis aún está pendiente. Pagos/reembolsos, reservas temporales, roles globales de superadministración, archivos y operación cloud productiva quedan fuera.

## Dominio

- Organizaciones, usuarios y membresías con roles `owner`, `admin`, `operator` y `participant`.
- Eventos públicos y privados con fechas, modalidad, capacidad y configuración de lista de espera.
- Reservas confirmadas, canceladas o en espera; bloqueo transaccional evita sobreventa.
- Promoción manual FIFO, auditoría de acciones y avisos en aplicación/correo.
- Asistencia registrada por personal autorizado o mediante QR de un solo uso.

## Arquitectura

- Backend: PHP 8.5 y Laravel 13, organizado como monolito modular.
- API REST: JSON, JWT de acceso y refresh token rotativo en cookie HttpOnly.
- Persistencia: PostgreSQL 16 como fuente de verdad, con aislamiento por aplicación y RLS cuando se complete ADR-007.
- Protección y caché: Redis privado para rate limiting distribuido y caché selectiva no autoritativa; no guarda contraseñas ni tokens.
- Frontend: SPA React, TypeScript y Vite, conectada a API real (sin fallback mock).
- Entorno objetivo: Docker Compose con PostgreSQL, Redis, backend, worker Laravel Queue y frontend. El Compose actual aún no integra Redis.

## Documentación

- [ADRs](Docs/ADRs/)
- [Aclaración de alcance de ADR-006](Docs/ADR-006_ACLARAMIENTO.md)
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

   En `backend/.env`, usa `DB_PASSWORD=eventflow` para coincidir con la configuración local de Compose y genera `APP_KEY` con Artisan.

2. Instala dependencias, genera la clave y levanta servicios:

   ```bash
   docker compose run --rm backend composer install
   docker compose run --rm backend php artisan key:generate
   docker compose run --rm frontend npm install --package-lock=false
   docker compose up -d --build
   ```

3. Crea el esquema y datos de demostración:

   ```bash
   docker compose exec backend php artisan migrate
   docker compose exec backend php artisan db:seed
   ```

   La base de Compose queda expuesta en `127.0.0.1:5433` para evitar conflictos con PostgreSQL que ya esté usando el puerto `5432` del host. Backend, worker y frontend se conectan por la red interna de Compose.

   Composer y npm guardan sus dependencias en volúmenes Docker nombrados; así se instalan para Linux dentro del contenedor y no se mezclan con dependencias del host.

   El seeder idempotente crea `owner@eventflow.test` y `participante@eventflow.test`; la contraseña local por defecto es `ChangeMe123!` y puede cambiarse con `EVENTFLOW_DEMO_PASSWORD`. No reutilices esas credenciales en entornos compartidos.

4. Abre:
   - Frontend: `http://localhost:5173`
   - API: `http://localhost:8000/api/v1/health`
   - Laravel health: `http://localhost:8000/up`

Para revisar el correo de desarrollo, usa `MAIL_MAILER=log` y consulta el log Laravel. El worker de Compose procesa notificaciones con la cola PostgreSQL.

Este Compose es para desarrollo y demostración local, no una topología de producción. No ejecuta migraciones automáticamente al iniciar el servidor.
