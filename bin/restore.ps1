# Windows restore:  .\bin\restore.ps1 -File storage\backups\peoplehub-20261207-013000.sql.zip [-Target peoplehub_restore_test] [-Yes]
# Defaults to the database in .env. Restoring over a live database REPLACES its tables.
param([Parameter(Mandatory)][string]$File, [string]$Target, [switch]$Yes)
$ErrorActionPreference = "Stop"
$root = Split-Path $PSScriptRoot -Parent
$cfg = @{}
Get-Content "$root\.env" | Where-Object { $_ -match '^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS)=' } | ForEach-Object { $k, $v = $_ -split '=', 2; $cfg[$k] = $v.Trim() }
if (-not $Target) { $Target = $cfg.DB_NAME }
if (-not $Yes) {
    $ans = Read-Host "This will overwrite tables in '$Target'. Type the database name to continue"
    if ($ans -ne $Target) { Write-Host "Aborted."; exit 1 }
}
$mysql = if ($env:MYSQL) { $env:MYSQL } else { "C:\xampp\mysql\bin\mysql.exe" }
$tmp = Join-Path ([IO.Path]::GetTempPath()) ("ph-restore-" + [guid]::NewGuid())
New-Item -ItemType Directory $tmp | Out-Null
try {
    Expand-Archive -Path $File -DestinationPath $tmp
    $sql = Get-ChildItem $tmp -Filter *.sql | Select-Object -First 1
    if (-not $sql) { throw "No .sql file inside $File" }
    $env:MYSQL_PWD = $cfg.DB_PASS
    # cmd performs the < redirect so a large dump is never loaded into PowerShell's memory
    cmd /c "`"$mysql`" -h $($cfg.DB_HOST) -P $($cfg.DB_PORT) -u $($cfg.DB_USER) $Target < `"$($sql.FullName)`""
    if ($LASTEXITCODE -ne 0) { throw "mysql restore failed" }
    Write-Host "Restored $File into $Target."
} finally { Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue }
