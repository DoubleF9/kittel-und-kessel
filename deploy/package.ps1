# Erstellt dist/kittel-und-kessel.zip – genau die Dateien, die auf das Hetzner-Webhosting
# (Ordner public_html) hochgeladen werden. server/config.php wird NICHT mitgepackt:
# die legst du einmalig direkt auf dem Server an (Vorlage: server/config.sample.php).
#
#   powershell -ExecutionPolicy Bypass -File deploy\package.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$dist = Join-Path $root 'dist'
$stage = Join-Path $dist 'public_html'

# 1) PHP-Abhängigkeiten frisch installieren (über Docker, damit lokal kein PHP nötig ist)
docker run --rm -v "${root}\server:/app" -w /app composer:2 install --no-dev --optimize-autoloader --no-interaction --no-progress
if ($LASTEXITCODE -ne 0) { throw 'composer install fehlgeschlagen' }

# 2) Dateien zusammenstellen
if (Test-Path $dist) { Remove-Item -Recurse -Force $dist }
New-Item -ItemType Directory -Force $stage | Out-Null

$include = @('*.html', '.htaccess', 'css', 'js', 'fonts', 'images', 'ro', 'api', 'admin', 'server')
foreach ($item in $include) {
    Get-Item -Path (Join-Path $root $item) -Force -ErrorAction SilentlyContinue | ForEach-Object {
        Copy-Item -Recurse -Force $_.FullName (Join-Path $stage $_.Name)
    }
}

# Nicht auf den Server: lokale Konfiguration, Tests, Docker-Konfiguration
foreach ($rel in @('server\config.php', 'server\config.docker.php', 'server\tests', 'server\sql\seed-dev.sql', 'server\sql\dev-test-db.sql')) {
    $p = Join-Path $stage $rel
    if (Test-Path $p) { Remove-Item -Recurse -Force $p }
}

# 3) Zip
$zip = Join-Path $dist 'kittel-und-kessel.zip'
Compress-Archive -Path (Join-Path $stage '*') -DestinationPath $zip
# Compress-Archive lässt versteckte Dateien (.htaccess) manchmal aus → prüfen
Add-Type -AssemblyName System.IO.Compression.FileSystem
$names = [IO.Compression.ZipFile]::OpenRead($zip).Entries.FullName
foreach ($must in @('.htaccess', 'api/.htaccess', 'server/.htaccess', 'server/vendor/autoload.php')) {
    if (-not ($names -contains $must -or $names -contains ($must -replace '/', '\'))) { Write-Warning "Fehlt im Zip: $must" }
}
Write-Host "Fertig: $zip  (Inhalt auch unter $stage)"
