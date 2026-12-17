param(
    [switch]$ProbarCorreo,
    [string]$Php = 'C:\xampp\php\php.exe'
)

$ErrorActionPreference = 'Stop'
$repo = Split-Path $PSScriptRoot
$path = Join-Path $env:LOCALAPPDATA 'MiniJira\smtp-settings.json'
if (-not (Test-Path -LiteralPath $path)) { throw 'Ejecuta primero scripts/configurar-correo.ps1.' }
$settings = Get-Content -LiteralPath $path -Raw | ConvertFrom-Json
$secret = ConvertTo-SecureString -String $settings.password_dpapi
$auth = [System.Net.NetworkCredential]::new('', $secret)
$previous = @{}
$environment = @('SMTP_HOST','SMTP_PORT','SMTP_ENCRYPTION','SMTP_USER','SMTP_FROM','SISTEMA_APP_URL',
    'SMTP_PASSWORD','SISTEMA_MAIL_DRIVER','SISTEMA_REMINDER_EMAIL_ENABLED')
$sessionPath = Join-Path $repo 'storage\sessions'
New-Item -ItemType Directory -Path $sessionPath -Force | Out-Null

try {
    foreach ($name in $environment) {
        $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
    }
    foreach ($name in $environment[0..5]) {
        [Environment]::SetEnvironmentVariable($name, [string]$settings.$name, 'Process')
    }
    $smtpPassword = $auth.Password
    if ($settings.SMTP_HOST -eq 'smtp.gmail.com') { $smtpPassword = $smtpPassword -replace '\s', '' }
    $env:SMTP_PASSWORD = $smtpPassword
    $env:SISTEMA_MAIL_DRIVER = 'smtp'
    $env:SISTEMA_REMINDER_EMAIL_ENABLED = '1'

    Push-Location $repo
    try {
        if ($ProbarCorreo) {
            & $Php -d "session.save_path=$sessionPath" -r 'require "app/bootstrap.php"; try { MailService::sendReminder((string) getenv("SMTP_FROM"), "Correo de prueba", "El servidor SMTP aceptó esta prueba de MiniJira.", base_url("login.php")); echo "Correo de prueba aceptado por SMTP.", PHP_EOL; } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }'
            if ($LASTEXITCODE -ne 0) { throw 'La prueba de correo falló.' }
        } else {
            & $Php -d "session.save_path=$sessionPath" database/migrate_beta.php
            if ($LASTEXITCODE -ne 0) { throw 'No se pudo preparar la base de datos para los recordatorios.' }
            Write-Output 'Recordatorios activos. Mantén este proceso en ejecución.'
            while ($true) {
                & $Php -d "session.save_path=$sessionPath" app/helpers/notification_cron.php | Out-Null
                Start-Sleep -Seconds 20
            }
        }
    } finally {
        Pop-Location
    }
} finally {
    foreach ($name in $previous.Keys) {
        [Environment]::SetEnvironmentVariable($name, $previous[$name], 'Process')
    }
}
