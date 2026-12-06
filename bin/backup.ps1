# Windows backup (XAMPP). Schedule with Task Scheduler (see docs/xampp-windows-deploy.md).
$ErrorActionPreference = "Stop"
$root = Split-Path $PSScriptRoot -Parent
$cfg = @{}
Get-Content "$root\.env" | Where-Object { $_ -match '^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS)=' } | ForEach-Object { $k, $v = $_ -split '=', 2; $cfg[$k] = $v.Trim() }
$dump = if ($env:MYSQLDUMP) { $env:MYSQLDUMP } else { "C:\xampp\mysql\bin\mysqldump.exe" }
$dest = Join-Path $root "storage\backups"; New-Item -ItemType Directory -Force $dest | Out-Null
$file = Join-Path $dest ("{0}-{1}.sql" -f $cfg.DB_NAME, (Get-Date -Format "yyyyMMdd-HHmmss"))
$env:MYSQL_PWD = $cfg.DB_PASS
& $dump -h $cfg.DB_HOST -P $cfg.DB_PORT -u $cfg.DB_USER --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file=$file $cfg.DB_NAME
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed" }
Compress-Archive -Path $file -DestinationPath "$file.zip" -Force; Remove-Item $file
Get-ChildItem $dest -Filter "$($cfg.DB_NAME)-*.zip" | Where-Object LastWriteTime -lt (Get-Date).AddDays(-14) | Remove-Item
Write-Host "Backup written: $file.zip"
