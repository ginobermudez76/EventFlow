$ErrorActionPreference = 'Stop'
$BaseUrl = "http://localhost:8000"

Write-Host "=== [1/8] Verificando estructura declarativa y ausencia de secretos rastreados ===" -ForegroundColor Cyan
docker compose config --quiet
if ($LASTEXITCODE -ne 0) { throw "compose.yaml inválido" }
$trackedEnv = git ls-files ".env" "backend/.env" "frontend/.env"
if ($trackedEnv) { throw "Archivos .env rastreados en Git: $trackedEnv" }
Write-Host "OK: compose.yaml válido y sin archivos .env versionados." -ForegroundColor Green

Write-Host "`n=== [2/8] Verificando estado healthy de servicios e imágenes optimizadas ===" -ForegroundColor Cyan
docker compose ps -a
docker images --format "table {{.Repository}}\t{{.Tag}}\t{{.Size}}" | Select-String -Pattern "REPOSITORY|eventflow|redis"

Write-Host "`n=== [3/8] Verificando ejecución sin usuario root (backend, queue, web) ===" -ForegroundColor Cyan
foreach ($svc in @("backend", "queue", "web")) {
    $who = (docker compose exec -T $svc whoami).Trim()
    $idOut = (docker compose exec -T $svc id).Trim()
    Write-Host "${svc}: user=$who | $idOut"
    if ($who -eq "root" -or $idOut -match "uid=0\(") {
        throw "El servicio $svc se ejecuta como root!"
    }
}
Write-Host "OK: Todos los contenedores de aplicación corren sin privilegios root." -ForegroundColor Green

Write-Host "`n=== [4/8] Verificando cierre de puertos de PostgreSQL y Redis desde el host ===" -ForegroundColor Cyan
foreach ($port in @(5432, 5433, 6379)) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $iar = $client.BeginConnect("127.0.0.1", $port, $null, $null)
        $open = $iar.AsyncWaitHandle.WaitOne(700, $false) -and $client.Connected
    } catch {
        $open = $false
    } finally {
        $client.Close()
    }
    Write-Host "Puerto host 127.0.0.1:$port accesible = $open"
    if ($open) { throw "El puerto $port no debe estar expuesto al host!" }
}
Write-Host "OK: Puertos de datos cerrados al exterior; acceso exclusivo por red bridge interna." -ForegroundColor Green

Write-Host "`n=== [5/8] Ejecutando flujo funcional E2E (JWT + Tenant + Transiciones + Queue Worker) ===" -ForegroundColor Cyan
$ownerLogin = Invoke-RestMethod -Method Post -Uri "$BaseUrl/api/v1/auth/login" -ContentType "application/json" -Body (@{
    email = "owner@eventflow.test"
    password = "ChangeMe123!"
} | ConvertTo-Json)
$ownerToken = $ownerLogin.data.token
$orgs = Invoke-RestMethod -Method Get -Uri "$BaseUrl/api/v1/organizations" -Headers @{ Authorization = "Bearer $ownerToken" }
$org = $orgs.data | Where-Object { $_.slug -eq "eventflow-demo" } | Select-Object -First 1
if (-not $org) { throw "Organización demo no encontrada." }

$stamp = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$eventPayload = @{
    title = "Taller Docker Endurecido $stamp"
    description = "Evento creado durante prueba E2E de validacion cruzada."
    modality = "virtual"
    visibility = "public"
    timezone = "America/Guayaquil"
    start_at = (Get-Date).ToUniversalTime().AddDays(7).ToString("yyyy-MM-ddTHH:mm:ssZ")
    end_at = (Get-Date).ToUniversalTime().AddDays(7).AddHours(2).ToString("yyyy-MM-ddTHH:mm:ssZ")
    capacity = 25
    waitlist_enabled = $true
} | ConvertTo-Json
$createdEvent = Invoke-RestMethod -Method Post -Uri "$BaseUrl/api/v1/organizations/$($org.id)/events" `
    -ContentType "application/json; charset=utf-8" `
    -Headers @{ Authorization = "Bearer $ownerToken"; "X-Organization-Id" = $org.id } `
    -Body ([System.Text.Encoding]::UTF8.GetBytes($eventPayload))
$eventId = $createdEvent.data.id
Write-Host "Evento creado en borrador: id=$eventId status=$($createdEvent.data.status)"

$publishedEvent = Invoke-RestMethod -Method Post -Uri "$BaseUrl/api/v1/organizations/$($org.id)/events/$eventId/publish" `
    -Headers @{ Authorization = "Bearer $ownerToken"; "X-Organization-Id" = $org.id }
$eventSlug = $publishedEvent.data.slug
Write-Host "Evento publicado: slug=$eventSlug status=$($publishedEvent.data.status)"

$partLogin = Invoke-RestMethod -Method Post -Uri "$BaseUrl/api/v1/auth/login" -ContentType "application/json" -Body (@{
    email = "participante@eventflow.test"
    password = "ChangeMe123!"
} | ConvertTo-Json)
$partToken = $partLogin.data.token

$reservation = Invoke-RestMethod -Method Post -Uri "$BaseUrl/api/v1/events/$eventId/registrations" `
    -Headers @{ Authorization = "Bearer $partToken"; "Idempotency-Key" = [guid]::NewGuid().ToString() }
$regId = $reservation.data.id
Write-Host "Reserva creada: id=$regId status=$($reservation.data.status)"

$cancelled = Invoke-RestMethod -Method Post -Uri "$BaseUrl/api/v1/registrations/$regId/cancel" `
    -Headers @{ Authorization = "Bearer $partToken"; "Idempotency-Key" = [guid]::NewGuid().ToString() }
Write-Host "Reserva actualizada: id=$regId status=$($cancelled.data.status)"

Start-Sleep -Seconds 5
Write-Host "Logs recientes del Queue Worker:"
docker compose logs --tail=10 queue
$notifs = Invoke-RestMethod -Method Get -Uri "$BaseUrl/api/v1/me/notifications" -Headers @{ Authorization = "Bearer $partToken" }
Write-Host "Notificaciones asíncronas procesadas para participante: total=$($notifs.data.Count)"
if ($notifs.data.Count -lt 1) { throw "No se encontraron notificaciones procesadas por el Queue Worker." }

Write-Host "`n=== [6/8] Monitoreo de consumo de recursos (docker compose stats) ===" -ForegroundColor Cyan
docker compose stats --no-stream

Write-Host "`n=== [7/8] Verificando persistencia con volúmenes nombrados tras down y up -d ===" -ForegroundColor Cyan
docker compose down
docker compose up -d
Start-Sleep -Seconds 15
$persistedEvent = Invoke-RestMethod -Method Get -Uri "$BaseUrl/api/v1/events/$eventSlug"
if ($persistedEvent.data.id -ne $eventId) { throw "El evento no persistió tras recrear contenedores!" }
Write-Host "OK: Evento $eventSlug ($eventId) persistió intacto tras docker compose down && docker compose up -d." -ForegroundColor Green

Write-Host "`n=== [8/8] Verificando resiliencia y reinicio automático (restart: unless-stopped) ===" -ForegroundColor Cyan
docker compose exec -T queue sh -c "kill -TERM 1" 2>$null
Start-Sleep -Seconds 8
$queueId = (docker compose ps -q queue).Trim()
$restartInfo = (docker inspect --format "RestartCount={{.RestartCount}} Status={{.State.Status}} Health={{.State.Health.Status}}" $queueId).Trim()
Write-Host "Queue Worker tras caída simulada: $restartInfo"
if ($restartInfo -notmatch "Status=running") { throw "El contenedor queue no se recuperó automáticamente!" }

Write-Host "`nAUDITORÍA Y FLUJO E2E COMPLETADOS CON ÉXITO." -ForegroundColor Green
