<#
.SYNOPSIS
    Met à jour STRIPE_WEBHOOK_SECRET puis lance l'écoute des webhooks Stripe.

.DESCRIPTION
    Lit STRIPE_SECRET dans .env, récupère le secret de signature via la CLI Stripe,
    l'enregistre dans .env, puis démarre `stripe listen` vers l'application locale.
    Utilise STRIPE_API_KEY pour éviter de dépendre de `stripe login`.

.PARAMETER Url
    URL de destination des webhooks. Par défaut : http://127.0.0.1:8000/stripe/webhook

.PARAMETER Check
    Met à jour .env puis quitte sans démarrer l'écoute.

.EXAMPLE
    .\scripts\stripe-listen.ps1
    .\scripts\stripe-listen.ps1 -Check
#>
[CmdletBinding()]
param(
    [string]$Url = 'http://127.0.0.1:8000/stripe/webhook',
    [switch]$Check
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $root '.env'

function Find-StripeCli {
    $command = Get-Command stripe -ErrorAction SilentlyContinue
    if ($command) {
        return $command.Source
    }

    $paths = @(
        (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages'),
        (Join-Path $env:LOCALAPPDATA 'Programs'),
        $env:ProgramFiles
    )

    foreach ($path in $paths) {
        if (-not (Test-Path $path)) {
            continue
        }

        $found = Get-ChildItem -Path $path -Filter stripe.exe -Recurse -ErrorAction SilentlyContinue |
            Select-Object -First 1 -ExpandProperty FullName

        if ($found) {
            return $found
        }
    }

    throw "Stripe CLI introuvable. Installez-la avec : winget install --id Stripe.StripeCli -e"
}

function Read-DotEnvValue([string]$Path, [string]$Name) {
    $line = Get-Content $Path |
        Where-Object { $_ -match '^' + [regex]::Escape($Name) + '=' } |
        Select-Object -First 1

    if (-not $line) {
        return $null
    }

    return ($line -split '=', 2)[1].Trim().Trim('"').Trim("'")
}

function Set-DotEnvValue([string]$Path, [string]$Name, [string]$Value) {
    $content = [System.IO.File]::ReadAllText($Path)
    $pattern = '(?m)^' + [regex]::Escape($Name) + '=.*$'

    if ([regex]::IsMatch($content, $pattern)) {
        $content = [regex]::Replace($content, $pattern, $Name + '=' + $Value)
    } else {
        $content = $content.TrimEnd() + [Environment]::NewLine + $Name + '=' + $Value + [Environment]::NewLine
    }

    [System.IO.File]::WriteAllText($Path, $content, (New-Object System.Text.UTF8Encoding($false)))
}

if (-not (Test-Path $envFile)) {
    throw "Fichier .env introuvable : $envFile"
}

$stripe = Find-StripeCli
$apiKey = Read-DotEnvValue $envFile 'STRIPE_SECRET'

if ([string]::IsNullOrWhiteSpace($apiKey)) {
    throw "STRIPE_SECRET est vide dans .env. Ajoutez votre clé sk_test_... avant de continuer."
}

$env:STRIPE_API_KEY = $apiKey

Write-Host 'Récupération du secret de signature Stripe...' -ForegroundColor Cyan
$secret = ((& $stripe listen --print-secret) | Select-Object -Last 1).Trim()

if ($secret -notmatch '^whsec_') {
    throw "Secret Stripe inattendu : $secret"
}

Set-DotEnvValue $envFile 'STRIPE_WEBHOOK_SECRET' $secret
Write-Host 'STRIPE_WEBHOOK_SECRET mis à jour dans .env' -ForegroundColor Green

if (Test-Path (Join-Path $root 'bootstrap\cache\config.php')) {
    Write-Host "Attention : la configuration est mise en cache. Lancez 'php artisan config:clear' avant de tester." -ForegroundColor Yellow
}

if ($Check) {
    Write-Host 'Vérification terminée (mode -Check).' -ForegroundColor Green
    return
}

Write-Host "Écoute des webhooks vers $Url (Ctrl+C pour arrêter)..." -ForegroundColor Cyan
& $stripe listen --all-snapshot --forward-to $Url
