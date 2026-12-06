# Windows (XAMPP / Windows Server) deploy. Run in PowerShell from the project root:  .\bin\deploy.ps1 [-Branch main]
param([string]$Branch = "main")
$ErrorActionPreference = "Stop"
Set-Location (Join-Path $PSScriptRoot "..")
Write-Host "==> Backing up database first"; & .\bin\backup.ps1
Write-Host "==> Updating code ($Branch)"; git fetch origin $Branch; git merge --ff-only "origin/$Branch"
Write-Host "==> Installing dependencies"; composer install --no-dev --optimize-autoloader --no-interaction
Write-Host "==> Migrating"; php bin\migrate.php
Write-Host "==> Done. Version: $(git rev-parse --short HEAD)"
