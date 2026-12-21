#!/bin/sh
set -eu

BASE_URL="${BASE_URL:-http://localhost:8000}"

echo "=== [1/8] Verificando estructura declarativa compose.yaml ==="
docker compose config --quiet
echo "OK: compose.yaml valido."

echo "=== [2/8] Estado de contenedores e imagenes ==="
docker compose ps -a
docker images --format "table {{.Repository}}\t{{.Tag}}\t{{.Size}}" | grep -E "REPOSITORY|eventflow|redis" || true

echo "=== [3/8] Verificando usuario non-root en backend, queue y web ==="
for svc in backend queue web; do
  WHO="$(docker compose exec -T "$svc" whoami | tr -d '\r')"
  ID_OUT="$(docker compose exec -T "$svc" id | tr -d '\r')"
  echo "$svc -> user=$WHO | $ID_OUT"
  if [ "$WHO" = "root" ]; then
    echo "ERROR: $svc corre como root" >&2
    exit 1
  fi
done

echo "=== [4/8] Verificando cierre de puertos 5432, 5433 y 6379 en el host ==="
for port in 5432 5433 6379; do
  if (echo >/dev/tcp/127.0.0.1/"$port") >/dev/null 2>&1; then
    echo "ERROR: Puerto $port accesible desde el host" >&2
    exit 1
  fi
  echo "Puerto host 127.0.0.1:$port cerrado correctamente"
done

echo "=== [5/8] Verificando Gateway HTTP (/up, /api/v1/health, /api/v1/events y SPA) ==="
curl -fsS "$BASE_URL/up" >/dev/null
curl -fsS "$BASE_URL/api/v1/health" | grep -q '"status":"ok"'
curl -fsS "$BASE_URL/api/v1/events" | grep -q '"data":'
curl -fsS "$BASE_URL/" | grep -qi '<!doctype html>'
echo "OK: SPA y API responden por el unico punto de entrada HTTP ($BASE_URL)."

echo "=== [6/8] Consumo de recursos (docker compose stats --no-stream) ==="
docker compose stats --no-stream

echo "=== [7/8] Verificando persistencia tras docker compose down && docker compose up -d ==="
docker compose down
docker compose up -d
sleep 15
curl -fsS "$BASE_URL/api/v1/events" | grep -q '"encuentro-de-comunidad-eventflow"'
echo "OK: Datos persistidos en volumenes nombrados."

echo "=== [8/8] Verificando reinicio automatico ante caida de proceso ==="
docker compose exec -T queue sh -c "kill -TERM 1" >/dev/null 2>&1 || true
sleep 8
QUEUE_ID="$(docker compose ps -q queue)"
docker inspect --format 'RestartCount={{.RestartCount}} Status={{.State.Status}} Health={{.State.Health.Status}}' "$QUEUE_ID"
docker compose ps

echo "VERIFICACION COMPLETADA CON EXITO."
