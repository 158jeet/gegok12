param(
    [string]$PublicIp = "59.90.66.12",
    [string]$CertificateEmail = ""
)

$ErrorActionPreference = "Stop"

function Invoke-Compose([string[]]$ComposeArgs) {
    & docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml @ComposeArgs
    if ($LASTEXITCODE -ne 0) { throw "Docker Compose command failed." }
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw "Docker Desktop is required. Install Docker Desktop with WSL2 support first."
}

docker compose version | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Docker Compose is unavailable." }

$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $Root

if (-not (Test-Path '.env.school')) {
    Copy-Item 'deploy\windows\.env.production.example' '.env.school'
    Write-Host "Created .env.school. Fill DB_PASSWORD, TAGORE_DB_ROOT_PASSWORD, TAGORE_SCHOOL_IDS (first bootstrap), and the TAGORE_OWNER_* values, then run this script again." -ForegroundColor Yellow
    exit 2
}

$envText = Get-Content '.env.school' -Raw

if ($envText -match '(?m)^DB_PASSWORD=\s*$' -or $envText -match '(?m)^TAGORE_DB_ROOT_PASSWORD=\s*$') {
    throw "Set DB_PASSWORD and TAGORE_DB_ROOT_PASSWORD in .env.school before deployment."
}

if ($envText -match '(?m)^APP_KEY=\s*$') {
    $bytes = New-Object byte[] 32
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $rng.GetBytes($bytes)
    } finally {
        $rng.Dispose()
    }
    $generatedKey = 'base64:' + [Convert]::ToBase64String($bytes)
    $envText = $envText -replace '(?m)^APP_KEY=.*$', "APP_KEY=$generatedKey"
    Set-Content '.env.school' $envText -NoNewline
    Write-Host "[Tagore] Generated and persisted production APP_KEY." -ForegroundColor Cyan
}

New-Item -ItemType Directory -Force -Path 'deploy\windows\letsencrypt' | Out-Null
New-Item -ItemType Directory -Force -Path 'deploy\windows\acme-challenge' | Out-Null

$lanIp = $null
try {
    $lanIp = Get-NetIPConfiguration -ErrorAction Stop |
        Where-Object { $_.IPv4DefaultGateway -and $_.IPv4Address } |
        ForEach-Object { $_.IPv4Address.IPAddress } |
        Where-Object { $_ -match '^\d{1,3}(\.\d{1,3}){3}$' } |
        Select-Object -First 1
} catch {
    $lanIp = $null
}

if (-not $lanIp) {
    $ipconfig = ipconfig.exe
    $lanIp = $ipconfig |
        Select-String -Pattern 'IPv4 Address|IPv4-Adresse' |
        ForEach-Object {
            if ($_.Line -match '(\d{1,3}(?:\.\d{1,3}){3})') { $matches[1] }
        } |
        Where-Object { $_ -notmatch '^(127\.|169\.254\.|172\.(1[6-9]|2\d|3[01])\.|192\.168\.56\.)' } |
        Select-Object -First 1
}

if (-not $lanIp) {
    throw "Could not detect the server LAN IPv4 address."
}

Write-Host "Tagore server LAN IP: $lanIp" -ForegroundColor Cyan
Write-Host "Tagore public IP:      $PublicIp" -ForegroundColor Cyan

Get-NetFirewallRule -DisplayName "Tagore ERP HTTPS" -ErrorAction SilentlyContinue | Remove-NetFirewallRule
Get-NetFirewallRule -DisplayName "Tagore ERP HTTP" -ErrorAction SilentlyContinue | Remove-NetFirewallRule
New-NetFirewallRule -DisplayName "Tagore ERP HTTPS" -Direction Inbound -Protocol TCP -LocalPort 443 -Action Allow -Profile Any | Out-Null
New-NetFirewallRule -DisplayName "Tagore ERP HTTP" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Any | Out-Null

$envText = $envText -replace '(?m)^APP_ENV=.*$', 'APP_ENV=production'
$envText = $envText -replace '(?m)^APP_DEBUG=.*$', 'APP_DEBUG=false'
$envText = $envText -replace '(?m)^APP_URL=.*$', "APP_URL=https://$PublicIp"
$envText = $envText -replace '(?m)^SESSION_SECURE_COOKIE=.*$', 'SESSION_SECURE_COOKIE=true'
Set-Content '.env.school' $envText -NoNewline

Write-Host "[Tagore] Pulling infrastructure images..." -ForegroundColor Cyan
Invoke-Compose @('pull', 'db', 'redis')

Write-Host "[Tagore] Building the single shared Laravel application image..." -ForegroundColor Cyan
Invoke-Compose @('up', '-d', '--build', 'db', 'redis')

Write-Host "[Tagore] Initializing Laravel in an isolated one-off container..." -ForegroundColor Cyan
Invoke-Compose @('run', '--rm', 'app', 'sh', '-lc', 'test -d /var/www/html/storage/framework/views && test -d /var/www/html/storage/framework/cache/data && test -d /var/www/html/storage/framework/sessions && test -d /var/www/html/bootstrap/cache && echo "[Tagore] Laravel storage paths OK" && php artisan migrate --force && php artisan optimize:clear')

function Get-EnvValue([string]$Name, [string]$Text) {
    $match = [regex]::Match($Text, "(?m)^$([regex]::Escape($Name))=(.*)$")
    if (-not $match.Success) { return "" }
    return $match.Groups[1].Value.Trim().Trim('"').Trim("'")
}

$tagoreSchoolIds = Get-EnvValue 'TAGORE_SCHOOL_IDS' $envText
if ($tagoreSchoolIds) {
    $env:TAGORE_SCHOOL_IDS = $tagoreSchoolIds
} else {
    Remove-Item Env:TAGORE_SCHOOL_IDS -ErrorAction SilentlyContinue
}

Write-Host "[Tagore] Creating the production-safe institution and role registry..." -ForegroundColor Cyan
Invoke-Compose @('run', '--rm', '-e', 'TAGORE_SCHOOL_IDS', 'app', 'php', 'artisan', 'db:seed', '--class=TagorePrototypeSeeder', '--force')

Write-Host "[Tagore] Installing default daily operational audit templates..." -ForegroundColor Cyan
Invoke-Compose @('run', '--rm', 'app', 'php', 'artisan', 'db:seed', '--class=TagoreOperationalAuditTemplateSeeder', '--force')

$env:TAGORE_OWNER_EMAIL = Get-EnvValue 'TAGORE_OWNER_EMAIL' $envText
$env:TAGORE_OWNER_NAME = Get-EnvValue 'TAGORE_OWNER_NAME' $envText
$env:TAGORE_OWNER_PASSWORD = Get-EnvValue 'TAGORE_OWNER_PASSWORD' $envText

Write-Host "[Tagore] Ensuring exactly one group-wide Owner account..." -ForegroundColor Cyan
Invoke-Compose @('run', '--rm', '-e', 'TAGORE_OWNER_EMAIL', '-e', 'TAGORE_OWNER_NAME', '-e', 'TAGORE_OWNER_PASSWORD', 'app', 'php', 'artisan', 'tagore:owner:bootstrap')

Remove-Item Env:TAGORE_OWNER_EMAIL -ErrorAction SilentlyContinue
Remove-Item Env:TAGORE_OWNER_NAME -ErrorAction SilentlyContinue
Remove-Item Env:TAGORE_OWNER_PASSWORD -ErrorAction SilentlyContinue
if ($envText -match '(?m)^TAGORE_OWNER_PASSWORD=.+$') {
    $envText = $envText -replace '(?m)^TAGORE_OWNER_PASSWORD=.*$', 'TAGORE_OWNER_PASSWORD='
    Set-Content '.env.school' $envText -NoNewline
    Write-Host "[Tagore] Cleared the one-time Owner bootstrap password from .env.school." -ForegroundColor Cyan
}
Remove-Item Env:TAGORE_SCHOOL_IDS -ErrorAction SilentlyContinue

Write-Host "[Tagore] Starting application and queue worker from the same verified image..." -ForegroundColor Cyan
Invoke-Compose @('up', '-d', 'app', 'worker')

$certPath = Join-Path $Root ("deploy\windows\letsencrypt\live\" + $PublicIp + "\fullchain.pem")

if (-not (Test-Path $certPath)) {
    if (-not $CertificateEmail) {
        $CertificateEmail = Read-Host "Email for Let's Encrypt certificate notices (optional; press Enter to continue without one)"
    }

    Write-Host "[Tagore] Temporarily stopping web container so Certbot can use port 80..." -ForegroundColor Cyan
    Invoke-Compose @('stop', 'web')

    $certbotArgs = @(
        'run', '--rm', '-p', '80:80',
        '-v', ($Root + '\deploy\windows\letsencrypt:/etc/letsencrypt'),
        'certbot/certbot:latest',
        'certonly', '--standalone',
        '--preferred-profile', 'shortlived',
        '--ip-address', $PublicIp,
        '--cert-name', $PublicIp,
        '--agree-tos',
        '--non-interactive'
    )

    if ($CertificateEmail) {
        $certbotArgs += @('--email', $CertificateEmail)
    } else {
        $certbotArgs += '--register-unsafely-without-email'
    }

    & docker @certbotArgs
    if ($LASTEXITCODE -ne 0) {
        Invoke-Compose @('start', 'web')
        throw "Let's Encrypt certificate issuance failed. Check that TCP 80 is forwarded to this server and that $PublicIp is the router's actual WAN IP."
    }
}

Write-Host "[Tagore] Starting HTTPS reverse proxy..." -ForegroundColor Cyan
Invoke-Compose @('up', '-d', 'web')

$renewArgs = @(
    'run', '--rm',
    '-v', ($Root + '\deploy\windows\letsencrypt:/etc/letsencrypt'),
    '-v', ($Root + '\deploy\windows\acme-challenge:/var/www/acme'),
    'certbot/certbot:latest',
    'reconfigure',
    '--cert-name', $PublicIp,
    '--webroot-path', '/var/www/acme',
    '--preferred-profile', 'shortlived',
    '--non-interactive'
)
& docker @renewArgs
if ($LASTEXITCODE -ne 0) {
    throw "Could not configure automatic webroot renewal."
}

Write-Host "[Tagore] Final Laravel optimization..." -ForegroundColor Cyan
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'config:cache')
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'route:cache')
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'view:cache')

Write-Host "[Tagore] Running final service health checks..." -ForegroundColor Cyan
$runningServices = (& docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml ps --services --filter status=running)
if ($LASTEXITCODE -ne 0) { throw "Could not inspect Docker service state." }

foreach ($requiredService in @('app','web','worker','db','redis')) {
    if ($runningServices -notcontains $requiredService) {
        & docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml ps
        throw "Required service '$requiredService' is not running."
    }
}

Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'about')
if ($LASTEXITCODE -ne 0) { throw "Laravel runtime health check failed." }

$http80 = Test-NetConnection -ComputerName $lanIp -Port 80 -WarningAction SilentlyContinue
$https443 = Test-NetConnection -ComputerName $lanIp -Port 443 -WarningAction SilentlyContinue
if (-not $http80.TcpTestSucceeded) { throw "TCP 80 is not reachable on LAN address $lanIp." }
if (-not $https443.TcpTestSucceeded) { throw "TCP 443 is not reachable on LAN address $lanIp." }

Write-Host "[Tagore] Installing certificate renewal task..." -ForegroundColor Cyan
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $Root 'deploy\windows\Install-TagoreServerTask.ps1')
if ($LASTEXITCODE -ne 0) {
    throw "Could not install the Tagore certificate renewal scheduled task."
}

Write-Host ""
Write-Host "TAGORE ERP SERVER READY" -ForegroundColor Green
Write-Host "LAN:    https://$lanIp"
Write-Host "Public: https://$PublicIp"
Write-Host ""
Write-Host "Do NOT forward or expose 3306, 6379, 8080, 9000 or Docker ports." -ForegroundColor Yellow
Write-Host "The router must forward TCP 80 and 443 to $lanIp."
) {
    $envText = $envText -replace '(?m)^TAGORE_OWNER_PASSWORD=.*
Invoke-Compose @('up', '-d', 'app', 'worker')

$certPath = Join-Path $Root ("deploy\windows\letsencrypt\live\" + $PublicIp + "\fullchain.pem")

if (-not (Test-Path $certPath)) {
    if (-not $CertificateEmail) {
        $CertificateEmail = Read-Host "Email for Let's Encrypt certificate notices (optional; press Enter to continue without one)"
    }

    Write-Host "[Tagore] Temporarily stopping web container so Certbot can use port 80..." -ForegroundColor Cyan
    Invoke-Compose @('stop', 'web')

    $certbotArgs = @(
        'run', '--rm', '-p', '80:80',
        '-v', ($Root + '\deploy\windows\letsencrypt:/etc/letsencrypt'),
        'certbot/certbot:latest',
        'certonly', '--standalone',
        '--preferred-profile', 'shortlived',
        '--ip-address', $PublicIp,
        '--cert-name', $PublicIp,
        '--agree-tos',
        '--non-interactive'
    )

    if ($CertificateEmail) {
        $certbotArgs += @('--email', $CertificateEmail)
    } else {
        $certbotArgs += '--register-unsafely-without-email'
    }

    & docker @certbotArgs
    if ($LASTEXITCODE -ne 0) {
        Invoke-Compose @('start', 'web')
        throw "Let's Encrypt certificate issuance failed. Check that TCP 80 is forwarded to this server and that $PublicIp is the router's actual WAN IP."
    }
}

Write-Host "[Tagore] Starting HTTPS reverse proxy..." -ForegroundColor Cyan
Invoke-Compose @('up', '-d', 'web')

$renewArgs = @(
    'run', '--rm',
    '-v', ($Root + '\deploy\windows\letsencrypt:/etc/letsencrypt'),
    '-v', ($Root + '\deploy\windows\acme-challenge:/var/www/acme'),
    'certbot/certbot:latest',
    'reconfigure',
    '--cert-name', $PublicIp,
    '--webroot-path', '/var/www/acme',
    '--preferred-profile', 'shortlived',
    '--non-interactive'
)
& docker @renewArgs
if ($LASTEXITCODE -ne 0) {
    throw "Could not configure automatic webroot renewal."
}

Write-Host "[Tagore] Final Laravel optimization..." -ForegroundColor Cyan
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'config:cache')
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'route:cache')
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'view:cache')

Write-Host "[Tagore] Running final service health checks..." -ForegroundColor Cyan
$runningServices = (& docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml ps --services --filter status=running)
if ($LASTEXITCODE -ne 0) { throw "Could not inspect Docker service state." }

foreach ($requiredService in @('app','web','worker','db','redis')) {
    if ($runningServices -notcontains $requiredService) {
        & docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml ps
        throw "Required service '$requiredService' is not running."
    }
}

Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'about')
if ($LASTEXITCODE -ne 0) { throw "Laravel runtime health check failed." }

$http80 = Test-NetConnection -ComputerName $lanIp -Port 80 -WarningAction SilentlyContinue
$https443 = Test-NetConnection -ComputerName $lanIp -Port 443 -WarningAction SilentlyContinue
if (-not $http80.TcpTestSucceeded) { throw "TCP 80 is not reachable on LAN address $lanIp." }
if (-not $https443.TcpTestSucceeded) { throw "TCP 443 is not reachable on LAN address $lanIp." }

Write-Host "[Tagore] Installing certificate renewal task..." -ForegroundColor Cyan
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $Root 'deploy\windows\Install-TagoreServerTask.ps1')
if ($LASTEXITCODE -ne 0) {
    throw "Could not install the Tagore certificate renewal scheduled task."
}

Write-Host ""
Write-Host "TAGORE ERP SERVER READY" -ForegroundColor Green
Write-Host "LAN:    https://$lanIp"
Write-Host "Public: https://$PublicIp"
Write-Host ""
Write-Host "Do NOT forward or expose 3306, 6379, 8080, 9000 or Docker ports." -ForegroundColor Yellow
Write-Host "The router must forward TCP 80 and 443 to $lanIp."
, 'TAGORE_OWNER_PASSWORD='
    Set-Content '.env.school' $envText -NoNewline
    Write-Host "[Tagore] Cleared the one-time Owner bootstrap password from .env.school." -ForegroundColor Cyan
}
Remove-Item Env:TAGORE_SCHOOL_IDS -ErrorAction SilentlyContinue

Write-Host "[Tagore] Starting application and queue worker from the same verified image..." -ForegroundColor Cyan
Invoke-Compose @('up', '-d', 'app', 'worker')

$certPath = Join-Path $Root ("deploy\windows\letsencrypt\live\" + $PublicIp + "\fullchain.pem")

if (-not (Test-Path $certPath)) {
    if (-not $CertificateEmail) {
        $CertificateEmail = Read-Host "Email for Let's Encrypt certificate notices (optional; press Enter to continue without one)"
    }

    Write-Host "[Tagore] Temporarily stopping web container so Certbot can use port 80..." -ForegroundColor Cyan
    Invoke-Compose @('stop', 'web')

    $certbotArgs = @(
        'run', '--rm', '-p', '80:80',
        '-v', ($Root + '\deploy\windows\letsencrypt:/etc/letsencrypt'),
        'certbot/certbot:latest',
        'certonly', '--standalone',
        '--preferred-profile', 'shortlived',
        '--ip-address', $PublicIp,
        '--cert-name', $PublicIp,
        '--agree-tos',
        '--non-interactive'
    )

    if ($CertificateEmail) {
        $certbotArgs += @('--email', $CertificateEmail)
    } else {
        $certbotArgs += '--register-unsafely-without-email'
    }

    & docker @certbotArgs
    if ($LASTEXITCODE -ne 0) {
        Invoke-Compose @('start', 'web')
        throw "Let's Encrypt certificate issuance failed. Check that TCP 80 is forwarded to this server and that $PublicIp is the router's actual WAN IP."
    }
}

Write-Host "[Tagore] Starting HTTPS reverse proxy..." -ForegroundColor Cyan
Invoke-Compose @('up', '-d', 'web')

$renewArgs = @(
    'run', '--rm',
    '-v', ($Root + '\deploy\windows\letsencrypt:/etc/letsencrypt'),
    '-v', ($Root + '\deploy\windows\acme-challenge:/var/www/acme'),
    'certbot/certbot:latest',
    'reconfigure',
    '--cert-name', $PublicIp,
    '--webroot-path', '/var/www/acme',
    '--preferred-profile', 'shortlived',
    '--non-interactive'
)
& docker @renewArgs
if ($LASTEXITCODE -ne 0) {
    throw "Could not configure automatic webroot renewal."
}

Write-Host "[Tagore] Final Laravel optimization..." -ForegroundColor Cyan
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'config:cache')
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'route:cache')
Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'view:cache')

Write-Host "[Tagore] Running final service health checks..." -ForegroundColor Cyan
$runningServices = (& docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml ps --services --filter status=running)
if ($LASTEXITCODE -ne 0) { throw "Could not inspect Docker service state." }

foreach ($requiredService in @('app','web','worker','db','redis')) {
    if ($runningServices -notcontains $requiredService) {
        & docker compose --env-file .env.school -f deploy/windows/docker-compose.production.yml ps
        throw "Required service '$requiredService' is not running."
    }
}

Invoke-Compose @('exec', '-T', 'app', 'php', 'artisan', 'about')
if ($LASTEXITCODE -ne 0) { throw "Laravel runtime health check failed." }

$http80 = Test-NetConnection -ComputerName $lanIp -Port 80 -WarningAction SilentlyContinue
$https443 = Test-NetConnection -ComputerName $lanIp -Port 443 -WarningAction SilentlyContinue
if (-not $http80.TcpTestSucceeded) { throw "TCP 80 is not reachable on LAN address $lanIp." }
if (-not $https443.TcpTestSucceeded) { throw "TCP 443 is not reachable on LAN address $lanIp." }

Write-Host "[Tagore] Installing certificate renewal task..." -ForegroundColor Cyan
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $Root 'deploy\windows\Install-TagoreServerTask.ps1')
if ($LASTEXITCODE -ne 0) {
    throw "Could not install the Tagore certificate renewal scheduled task."
}

Write-Host ""
Write-Host "TAGORE ERP SERVER READY" -ForegroundColor Green
Write-Host "LAN:    https://$lanIp"
Write-Host "Public: https://$PublicIp"
Write-Host ""
Write-Host "Do NOT forward or expose 3306, 6379, 8080, 9000 or Docker ports." -ForegroundColor Yellow
Write-Host "The router must forward TCP 80 and 443 to $lanIp."
