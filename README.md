# EventFlow

EventFlow es una plataforma SaaS multitenant (monolito modular en Laravel 13 + SPA en React/TypeScript) para que organizaciones publiquen eventos, administren cupos transaccionales, listas de espera y control de asistencia por QR. Opera con **PostgreSQL 16** (con Row-Level Security y separación estricta entre rol de migración y rol runtime) y **Redis 7** interno (limitación distribuida de solicitudes y caché selectiva) orquestados de forma endurecida mediante **Docker Compose**.

## Arquitectura de Red, Volúmenes y Contenedores Endurecidos

Toda la plataforma se ejecuta dentro de una red `bridge` privada dedicada (`eventflow_internal`) definida en [compose.yaml](compose.yaml). **PostgreSQL (`5432`)**, **Redis (`6379`)**, **PHP-FPM (`9000`)** y el **Queue Worker** carecen de directiva `ports:` y se comunican únicamente por DNS interno (`expose:`). El único punto de entrada publicado hacia la máquina anfitriona es el gateway HTTP no privilegiado **`web`** (`${APP_PORT:-8000}:8080`), que sirve el bundle estático compilado de la SPA y enruta `/api/*` y `/up` vía FastCGI hacia `backend:9000`.

```mermaid
flowchart TD
    Host["Máquina Anfitriona / Cliente HTTP<br/>Navegador / curl / Postman"]
    BlockedPG["Host -> localhost:5432 / 5433<br/>RECHAZADO (sin ports:)"]
    BlockedRD["Host -> localhost:6379<br/>RECHAZADO (sin ports:)"]

    subgraph Bridge["Red Privada Docker (eventflow_internal — driver: bridge)"]
        Web["web (Nginx 1.27 Alpine)<br/>USER appuser (UID 10001)<br/>SPA estática + Reverse Proxy FastCGI<br/>expose: 8080"]
        Backend["backend (PHP 8.5-FPM Alpine)<br/>USER appuser (UID 10001)<br/>API REST Laravel 13<br/>expose: 9000"]
        Queue["queue (PHP 8.5 CLI Worker)<br/>USER appuser (UID 10001)<br/>artisan queue:work database"]
        Migrate["migrate (One-Shot Init)<br/>USER appuser (UID 10001)<br/>artisan migrate --database=pgsql_migrations"]
        Postgres["postgres (PostgreSQL 16 Alpine)<br/>RLS FORCE + init-roles.sh<br/>expose: 5432 (solo red interna)"]
        Redis["redis (Redis 7 Alpine)<br/>maxmemory 128mb / volatile-lru / AOF<br/>expose: 6379 (solo red interna)"]
    end

    VolPG[("Volumen Nombrado<br/>postgres_data")]
    VolRD[("Volumen Nombrado<br/>redis_data")]

    Host -->|"Único puerto expuesto<br/>ports: 8000:8080"| Web
    BlockedPG -. "Conexión bloqueada" .-x Postgres
    BlockedRD -. "Conexión bloqueada" .-x Redis

    Web -->|"FastCGI /api/* y /up<br/>DNS: backend:9000"| Backend
    Backend -->|"Rol eventflow_app (NOBYPASSRLS)<br/>DNS: postgres:5432"| Postgres
    Backend -->|"Rate Limit HMAC + Caché<br/>DNS: redis:6379"| Redis
    Queue -->|"Jobs y Notificaciones RLS<br/>DNS: postgres:5432"| Postgres
    Queue -->|"Invalidación Caché<br/>DNS: redis:6379"| Redis
    Migrate -->|"Rol eventflow_migrator<br/>DNS: postgres:5432"| Postgres

    Postgres --- VolPG
    Redis --- VolRD
```

## Resumen de Auditoría y Endurecimiento (Antes vs. Después)

| Dimensión auditada | Antes (configuración inicial de desarrollo) | Después (arquitectura endurecida — `ADR-017` a `ADR-019`) |
| --- | --- | --- |
| **Manifiesto y secretos** | `docker-compose.yml` sin bloque `networks:` ni `env_file:`, contraseñas por defecto quemadas en YAML (`:-eventflow*`) y 3 archivos `.env` separados. | [compose.yaml](compose.yaml) declarativo (`services`, `networks`, `volumes`, `env_file`) con un único [.env.example](.env.example) sin secretos reales. |
| **Inmutabilidad y *bind mounts*** | Montajes del código fuente del host (`./backend:/var/www/html`, `./frontend:/app`) requerían `composer install` y `npm install` manuales previos. | Cero *bind mounts* en [compose.yaml](compose.yaml) (código y dependencias empaquetados en la imagen). Override opcional aislado en [compose.dev.yaml](compose.dev.yaml). |
| **Multi-Stage Builds y `.dockerignore`** | Imágenes de 1 sola etapa (`php artisan serve` con `composer` incluido y `node:22-alpine` con `npm run dev`), sin `.dockerignore`. | Multi-stage optimizados con `.dockerignore` por contexto: **Backend/Queue bajó de `886 MB` a `217 MB` (`-75.5%`)** y **Frontend/Gateway bajó de `239 MB` a `76.1 MB` (`-68.2%`)**. |
| **Privilegios de ejecución** | Contenedores `backend`, `queue` y `frontend` ejecutándose como `root` (`UID 0`). | Usuario sin privilegios `appuser` (`UID/GID 10001`), código en solo lectura y escritura restringida exclusivamente a `storage/` y `bootstrap/cache/`. |
| **Superficie de puertos** | Múltiples puertos publicados al host (`8000`, `5173` y PostgreSQL en `127.0.0.1:5433:5432`). | Cierre total de `ports:` en PostgreSQL y Redis (`expose:` interno); único punto de entrada HTTP en `web` (`8000:8080`). |
| **Persistencia de datos** | `postgres_data` presente, pero Redis sin volumen nombrado (`--save "" --appendonly "no"`). | Volúmenes nombrados `postgres_data` y `redis_data` gestionados por Docker que sobreviven a `docker compose down` y recreación de contenedores. |
| **Orden de arranque y resiliencia** | Sin `healthcheck` en `queue`/`web` y 6 pasos manuales para migrar y sembrar. | Sondas reales en `postgres`, `redis`, `backend` (FastCGI), `queue` y `web`, contenedor efímero `migrate` (`service_completed_successfully`) y `restart: unless-stopped`. |

## Despliegue Limpio Reproducible (1 solo comando)

### Requisitos
- **Docker** y **Docker Compose v2** (`docker compose version`).
- **Git** (no se requiere instalar PHP, Composer, Node.js, PostgreSQL ni Redis en la máquina anfitriona).

### Pasos exactos en una máquina limpia

**En Linux / macOS / Git Bash / WSL:**

```bash
git clone https://github.com/ginobermudez76/EventFlow.git
cd EventFlow
cp .env.example .env
docker compose up -d --build
```

**En Windows PowerShell:**

```powershell
git clone https://github.com/ginobermudez76/EventFlow.git
cd EventFlow
Copy-Item .env.example .env
docker compose up -d --build
```

Al ejecutar `docker compose up -d --build`:
1. `postgres` inicializa la base y ejecuta automáticamente `01-init-roles.sh` creando los roles separados `eventflow_migrator` y `eventflow_app` (`NOSUPERUSER`, `NOBYPASSRLS`).
2. `redis` inicia en la red interna con límite `128mb`, política `volatile-lru` y persistencia AOF sobre `redis_data`.
3. Una vez que `postgres` y `redis` reportan `healthy`, el servicio efímero `migrate` aplica todas las migraciones (incluidas las políticas PostgreSQL RLS) con `eventflow_migrator`, ejecuta el sembrado demo idempotente (`EVENTFLOW_SEED_ON_BOOT=true`) bajo `eventflow_app` y finaliza con `Exited (0)`.
4. `backend` (PHP-FPM) y `queue` (Worker) arrancan como `appuser` (`UID 10001`).
5. `web` (Nginx + SPA React compilada) arranca al estar `backend` `healthy` y publica el único puerto externo en [http://localhost:8000](http://localhost:8000).

### Puntos de acceso

- **Aplicación Web (SPA React):** [http://localhost:8000](http://localhost:8000)
- **Salud API JSON:** [http://localhost:8000/api/v1/health](http://localhost:8000/api/v1/health)
- **Salud Laravel:** [http://localhost:8000/up](http://localhost:8000/up)
- **Catálogo público de eventos:** [http://localhost:8000/api/v1/events](http://localhost:8000/api/v1/events)
- **Contrato OpenAPI:** [Docs/api/openapi.yaml](Docs/api/openapi.yaml)

### Cuentas demo para evaluación local

En un despliegue limpio con `EVENTFLOW_SEED_ON_BOOT=true`, todas las cuentas demo utilizan la contraseña `ChangeMe123!`:

| Organización | Correo | Rol | Propósito de prueba |
| --- | --- | --- | --- |
| EventFlow Demo | `owner@eventflow.test` | `owner` | Crear/publicar eventos, gestionar reservas y promover lista de espera |
| EventFlow Demo | `participante@eventflow.test` | Participante global | Crear/cancelar reservas, recibir notificaciones asíncronas y emitir QR |
| Andina Tech | `owner@andina.test` | `owner` | Administrar organización Andina Tech |
| Andina Tech | `admin@andina.test` | `admin` | Gestionar eventos y reservas |
| Andina Tech | `operator@andina.test` | `operator` | Registrar asistencia y validar QR de un solo uso |
| Costa Norte Dev | `owner@costa.test` | `owner` | Verificar aislamiento multitenant y bloqueo RLS cruzado |

## Diagnóstico en Vivo y Protocolo de Validación Cruzada (E2E)

Puedes ejecutar la verificación automatizada completa (que comprueba los 9 criterios de auditoría, flujo E2E con JWT + Tenant + Queue Worker, persistencia tras `down`/`up -d` y autorrecuperación ante caída):

- **PowerShell:** `.\infrastructure\scripts\verify-hardening.ps1`
- **Linux / macOS / Bash:** `sh infrastructure/scripts/verify-hardening.sh`

O ejecutar manualmente cada verificación desde la terminal:

### 1. Estado `healthy`, ausencia de puertos en BD/Redis y consumo de recursos

```bash
docker compose ps -a
docker compose stats --no-stream
docker compose logs -f backend queue web
```

### 2. Verificación de ejecución sin usuario `root` y estado de migraciones

```bash
docker compose exec -it backend whoami
docker compose exec -it backend id
docker compose exec -it queue whoami
docker compose exec -it queue id
docker compose exec -it backend php artisan migrate:status --database=pgsql_migrations
```

### 3. Prueba de cierre de puertos (`5432` y `6379`) desde la máquina anfitriona

```bash
# Linux / macOS (ambos deben fallar / rechazar conexión):
nc -zv 127.0.0.1 5432 || echo "5432 cerrado OK"
nc -zv 127.0.0.1 6379 || echo "6379 cerrado OK"
```

```powershell
# Windows PowerShell (TcpTestSucceeded debe ser False):
Test-NetConnection -ComputerName 127.0.0.1 -Port 5432
Test-NetConnection -ComputerName 127.0.0.1 -Port 6379
```

### 4. Prueba funcional End-to-End (JWT + Tenant + Background Jobs + Persistencia)

```bash
# 1) Login JWT como owner y obtención del token
TOKEN=$(curl -fsS -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"owner@eventflow.test","password":"ChangeMe123!"}' \
  | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')

# 2) Consulta de organizaciones del usuario autenticado
curl -fsS http://localhost:8000/api/v1/organizations \
  -H "Authorization: Bearer $TOKEN"

# 3) Verificar procesamiento de Background Jobs en el Worker y persistencia tras recrear contenedores
docker compose logs --tail=20 queue
docker compose down
docker compose up -d
curl -fsS http://localhost:8000/api/v1/events
```

*(Nota: `docker compose down` destruye los contenedores y la red pero conserva intactos `postgres_data` y `redis_data`. Solo `docker compose down --volumes` elimina los datos de forma intencional).*

### 5. Prueba de resiliencia y reinicio automático (`restart: unless-stopped`)

```bash
# Simular caída abrupta del proceso principal dentro del Worker:
docker compose exec -T queue sh -c "kill -TERM 1"
sleep 6
docker compose ps
docker inspect --format 'RestartCount={{.RestartCount}} Status={{.State.Status}} Health={{.State.Health.Status}}' "$(docker compose ps -q queue)"
```

## Desarrollo Local con Hot-Reload y Suite de Pruebas Automatizadas

El archivo principal [compose.yaml](compose.yaml) excluye deliberadamente `composer`, `phpunit` y *bind mounts*. Para trabajar localmente con código montado y ejecutar la suite de integración (PHPUnit contra PostgreSQL RLS real + Redis real y Laravel Pint), utiliza el override opcional [compose.dev.yaml](compose.dev.yaml):

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec backend composer install
docker compose -f compose.yaml -f compose.dev.yaml exec backend php artisan test
docker compose -f compose.yaml -f compose.dev.yaml exec backend php vendor/bin/pint --test
```

## Documentación Arquitectónica (ADRs)

- [Índice completo de ADRs](Docs/ADRs/)
- [ADR-007 — Aislamiento multitenant y PostgreSQL RLS](Docs/ADRs/ADR-007.md)
- [ADR-015 — Contenedorización y despliegue base](Docs/ADRs/ADR-015.md)
- [ADR-016 — Redis para protección de API y caché selectiva](Docs/ADRs/ADR-016.md)
- [ADR-017 — Auditoría, aislamiento de red y `compose.yaml` endurecido](Docs/ADRs/ADR-017.md)
- [ADR-018 — Multi-Stage Builds, `.dockerignore` y ejecución sin usuario `root`](Docs/ADRs/ADR-018.md)
- [ADR-019 — Healthchecks, orden de arranque, resiliencia y validación cruzada](Docs/ADRs/ADR-019.md)
- [README específico del Backend](backend/README.md) y [README del Frontend](frontend/README.md)
