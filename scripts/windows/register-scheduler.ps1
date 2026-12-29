# Registers a Windows Task Scheduler task that runs Laravel's scheduler every minute.
# Run in PowerShell from anywhere:  powershell -ExecutionPolicy Bypass -File scripts\windows\register-scheduler.ps1
# Remove it later with:             Unregister-ScheduledTask -TaskName "CronDashboardScheduler" -Confirm:$false

param(
    [string]$TaskName = "CronDashboardScheduler",
    [string]$Php = (Get-Command php -ErrorAction Stop).Source
)

$app = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
if (-not (Test-Path (Join-Path $app "artisan"))) { throw "artisan not found in $app" }

$action = New-ScheduledTaskAction -Execute $Php -Argument "artisan schedule:run" -WorkingDirectory $app
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5) `
    -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries

# Runs as the current user, only while logged in: no password stored. Change -LogonType for always-on servers.
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Force | Out-Null
Write-Host "Registered '$TaskName': $Php artisan schedule:run every minute in $app"
