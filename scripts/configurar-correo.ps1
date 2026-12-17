# Configura el correo para el proceso de recordatorios de MiniJira en Windows.
param(
    [string]$GmailAccount,
    [string]$MiniJiraUrl
)

$ErrorActionPreference = 'Stop'
$directory = Join-Path $env:LOCALAPPDATA 'MiniJira'
$path = Join-Path $directory 'smtp-settings.json'

if ($GmailAccount) {
    $hostName = 'smtp.gmail.com'
    $port = 587
    $encryption = 'tls'
    $user = $GmailAccount.Trim()
} else {
    $hostName = Read-Host 'Servidor SMTP [smtp.gmail.com]'
    if (-not $hostName) { $hostName = 'smtp.gmail.com' }
    $portText = Read-Host 'Puerto SMTP [587]'
    if (-not $portText) { $portText = '587' }
    $port = 0
    if (-not [int]::TryParse($portText, [ref]$port) -or $port -lt 1 -or $port -gt 65535) {
        throw 'El puerto SMTP no es válido.'
    }
    $encryption = Read-Host 'Cifrado TLS o SSL [tls]'
    if (-not $encryption) { $encryption = 'tls' }
    $encryption = $encryption.ToLowerInvariant()
    if ($encryption -notin @('tls','ssl')) { throw 'Elige TLS o SSL.' }
    $user = (Read-Host 'Correo de la cuenta emisora').Trim()
}

try { $address = [System.Net.Mail.MailAddress]::new($user) }
catch { throw 'Ingresa una dirección de correo válida.' }
if ($address.Address -ne $user) { throw 'Ingresa solo la dirección de correo.' }
$appUrl = ([string]$MiniJiraUrl).Trim()
if (-not $appUrl) {
    $appUrl = (Read-Host 'URL de MiniJira que los destinatarios pueden abrir desde su correo').Trim()
}
$uri = $null
if (-not [Uri]::TryCreate($appUrl, [UriKind]::Absolute, [ref]$uri) -or $uri.Scheme -notin @('http','https')) {
    throw 'Ingresa una URL completa que empiece con http:// o https://.'
}
$password = Read-Host 'Contraseña SMTP (en Gmail, contraseña de aplicación)' -AsSecureString
if ($password.Length -eq 0) { throw 'La contraseña está vacía.' }

$settings = [ordered]@{
    SMTP_HOST = $hostName
    SMTP_PORT = $port
    SMTP_ENCRYPTION = $encryption
    SMTP_USER = $user
    SMTP_FROM = $user
    SISTEMA_APP_URL = $appUrl
    password_dpapi = ConvertFrom-SecureString -SecureString $password
}
New-Item -ItemType Directory -Path $directory -Force | Out-Null
$settings | ConvertTo-Json | Set-Content -LiteralPath $path -Encoding UTF8
Write-Output "Configuración guardada en $path."
