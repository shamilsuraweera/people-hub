# Register PeopleHub's scheduled jobs in Windows Task Scheduler. Run once in an elevated PowerShell:
#   .\bin\install-tasks.ps1 [-Php C:\xampp\php\php.exe] [-Remove]
# Tasks run as SYSTEM so they keep working when nobody is logged in.
param([string]$Php = "C:\xampp\php\php.exe", [switch]$Remove)
$ErrorActionPreference = "Stop"
$root = Split-Path $PSScriptRoot -Parent
$every = { param($min) New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes $min) }
$jobs = @(
    @{ Name = "PeopleHub Backup";        Exe = "powershell.exe"; Args = "-NoProfile -ExecutionPolicy Bypass -File `"$root\bin\backup.ps1`""; Trigger = { New-ScheduledTaskTrigger -Daily -At 1:30am } },
    @{ Name = "PeopleHub Send Mail";     Exe = $Php;             Args = "`"$root\bin\send_mail.php`"";      Trigger = { & $every 1 } },
    @{ Name = "PeopleHub Reminders";     Exe = $Php;             Args = "`"$root\bin\remind_pending.php`""; Trigger = { New-ScheduledTaskTrigger -Weekly -DaysOfWeek Monday,Tuesday,Wednesday,Thursday,Friday -At 9:00am } },
    @{ Name = "PeopleHub Health Check";  Exe = "cmd.exe";        Args = "/c `"`"$Php`" `"$root\bin\healthcheck.php`" --quiet >> `"$root\storage\logs\health.log`" 2>&1`""; Trigger = { & $every 15 } },
    @{ Name = "PeopleHub Leave Accrual"; Exe = $Php;             Args = "`"$root\bin\accrue_leave.php`"";   Trigger = { New-ScheduledTaskTrigger -Once -At "2027-01-01 00:05" } }
)
foreach ($j in $jobs) {
    if ($Remove) { Unregister-ScheduledTask -TaskName $j.Name -Confirm:$false -ErrorAction SilentlyContinue; Write-Host "Removed $($j.Name)"; continue }
    $action = New-ScheduledTaskAction -Execute $j.Exe -Argument $j.Args -WorkingDirectory $root
    Register-ScheduledTask -TaskName $j.Name -Action $action -Trigger (& $j.Trigger) -User "SYSTEM" -RunLevel Highest -Force | Out-Null
    Write-Host "Registered $($j.Name)"
}
if (-not $Remove) { Write-Host "Leave accrual is registered for 1 Jan 2027 only: add a yearly trigger in Task Scheduler (or re-run this script each January)." }
