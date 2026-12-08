# EventFlow

EventFlow es una plataforma web para que organizaciones publiquen eventos, administren sus cupos y gestionen las reservas y la asistencia de participantes. El sistema está concebido como una aplicación SaaS multitenant: varias organizaciones utilizan la misma plataforma, con separación de sus datos y permisos.

## Propósito

El proyecto sirve como caso práctico de desarrollo integral de un flujo transaccional. Su foco académico es el proceso de reserva de un evento: consultar eventos publicados, solicitar o cancelar una reserva, validar la capacidad disponible y registrar la asistencia. La interfaz web permite operar el flujo; la API y la base de datos son responsables de validar las reglas de negocio, los permisos y la integridad.

EventFlow también se plantea como un proyecto de portafolio que pueda crecer por etapas. Las decisiones y capacidades de producto que excedan la entrega académica se conservan como evolución futura, sin convertirlas en requisitos del MVP.

## Dominio principal

- **Organizaciones:** cada organización administra sus propios eventos y operaciones.
- **Usuarios y membresías:** las personas se autentican y reciben permisos según su rol y su pertenencia a una organización.
- **Eventos:** pueden publicarse con fechas, modalidad y capacidad.
- **Reservas/inscripciones:** los participantes solicitan cupo y pueden cancelar; el sistema evita duplicados activos y sobreventa.
- **Asistencia:** el personal autorizado registra la presencia de los participantes.

El flujo central es: **publicar evento → reservar cupo → confirmar disponibilidad → cancelar o mantener la reserva → registrar asistencia**.

## Arquitectura y tecnologías previstas

- Backend: PHP y Laravel, organizado como monolito modular.
- API: REST, JSON y HTTPS.
- Persistencia: PostgreSQL como fuente de verdad.
- Frontend: SPA independiente con React, TypeScript y Vite.
- Entorno reproducible: Docker Compose.

La autenticación, autorización y resolución del tenant se aplican en el backend. La interfaz puede adaptar lo que muestra según el rol, pero no sustituye los controles de acceso de la API. Las operaciones de reserva deben preservar la capacidad disponible incluso ante solicitudes concurrentes.

## Alcance por etapas

### Entrega académica

Se priorizará un recorrido demostrable de gestión de eventos, autenticación y roles básicos, aislamiento entre organizaciones, reservas y cancelaciones, control de capacidad y registro básico de asistencia. El modelo y la implementación se limitarán a lo necesario para explicar y demostrar ese flujo.

### Evolución del portafolio

El diseño contempla ampliar EventFlow con capacidades como listas de espera, pagos y reembolsos, notificaciones, QR avanzado, archivos, auditoría ampliada, configuración de tenants, procesos asíncronos y endurecimiento operativo. Estas posibilidades no forman parte automáticamente de la entrega académica: se incorporarán mediante decisiones y etapas posteriores.

## Documentación arquitectónica

Las decisiones se documentan en [Docs/ADRs](Docs/ADRs/). La delimitación entre el MVP académico y la evolución del producto está en [ADR-006_ACLARAMIENTO.md](Docs/ADR-006_ACLARAMIENTO.md), junto con el modelo de datos en [ADR-006.md](Docs/ADRs/ADR-006.md).

Los ADR describen decisiones y propuestas de arquitectura; no implican por sí solos que todas las capacidades estén implementadas o aprobadas para la entrega actual.

## Entorno local reproducible (Docker Compose)

Para levantar PostgreSQL, el backend Laravel y el frontend React desde un checkout limpio (conforme a ADR-003 y ADR-015):

1. Copiar las plantillas de entorno (sin secretos reales en Git):

```bash
cp .env.example .env
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env
```

Asegurar en `backend/.env` la contraseña local (`DB_PASSWORD=eventflow`) y en `frontend/.env` `VITE_API_URL=http://localhost:8000/api/v1`.

2. Instalar dependencias iniciales de backend y frontend:

```bash
docker compose run --rm backend composer install
docker compose run --rm backend php artisan key:generate
docker compose run --rm frontend npm install
```

3. Levantar los servicios (`postgres`, `backend`, `frontend`):

```bash
docker compose up -d --build
```

4. Ejecutar las migraciones explícitamente (no se ejecutan de forma concurrente al arrancar el servidor web):

```bash
docker compose exec backend php artisan migrate
```

5. Accesos locales:
   - Frontend SPA: `http://localhost:5173`
   - Backend API / Health: `http://localhost:8000/api/v1/health` y `http://localhost:8000/up`
   - PostgreSQL: `127.0.0.1:5432` (enlazado solo a loopback local, con volumen persistente `postgres_data`)

### Desarrollo local vs. producción

Este `docker-compose.yml` está diseñado exclusivamente para desarrollo y demostración local (`php artisan serve`, Vite dev server y credenciales locales de ejemplo). No constituye una topología de producción: el despliegue productivo requerirá imágenes optimizadas, servidor web/PHP-FPM o equivalente, gestión de secretos fuera del repositorio, TLS, respaldos de PostgreSQL y un proveedor definido según ADR-015.
