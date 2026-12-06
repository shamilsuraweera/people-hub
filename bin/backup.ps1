# Windows backup (XAMPP). Schedule with Task Scheduler (see docs/xampp-windows-deploy.md).
$ErrorActionPreference = "Stop"
$root = Split-Path $PSScriptRoot -Parent
$cfg = @{}
Get-Content "$root\.env" | Where-Object { $_ -match '^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS|BACKUP_COPY_TO)=' } | ForEach-Object { $k, $v = $_ -split '=', 2; $cfg[$k] = $v.Trim() }
$dump = if ($env:MYSQLDUMP) { $env:MYSQLDUMP } else { "C:\xampp\mysql\bin\mysqldump.exe" }
$dest = Join-Path $root "storage\backups"; New-Item -ItemType Directory -Force $dest | Out-Null
$file = Join-Path $dest ("{0}-{1}.sql" -f $cfg.DB_NAME, (Get-Date -Format "yyyyMMdd-HHmmss"))
$env:MYSQL_PWD = $cfg.DB_PASS
& $dump -h $cfg.DB_HOST -P $cfg.DB_PORT -u $cfg.DB_USER --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file=$file $cfg.DB_NAME
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed" }
Compress-Archive -Path $file -DestinationPath "$file.zip" -Force; Remove-Item $file
Get-ChildItem $dest -Filter "$($cfg.DB_NAME)-*.zip" | Where-Object LastWriteTime -lt (Get-Date).AddDays(-14) | Remove-Item
# Optional off-box copy: set BACKUP_COPY_TO=\\nas\backups\peoplehub (or another drive) in .env
if ($cfg.BACKUP_COPY_TO) {
    try {
        New-Item -ItemType Directory -Force $cfg.BACKUP_COPY_TO | Out-Null
        Copy-Item "$file.zip" $cfg.BACKUP_COPY_TO -Force
        Get-ChildItem $cfg.BACKUP_COPY_TO -Filter "$($cfg.DB_NAME)-*.zip" | Where-Object LastWriteTime -lt (Get-Date).AddDays(-14) | Remove-Item
        Write-Host "Copied to $($cfg.BACKUP_COPY_TO)"
    } catch { Write-Error "OFFSITE COPY FAILED: $_"; exit 3 }
}
Write-Host "Backup written: $file.zip"
