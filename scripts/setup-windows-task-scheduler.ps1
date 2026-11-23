# ==============================================================================
# setup-windows-task-scheduler.ps1
# Mendaftarkan Laravel Schedule Runner ke Windows Task Scheduler (Setiap 1 Menit)
# Jalankan sebagai Administrator di PowerShell
# ==============================================================================

$taskName = "LaravelLabelInspectionScheduler"
$frontendDir = (Get-Item $PSScriptRoot).Parent.FullName

# Cari binary PHP di environment
$phpCmd = Get-Command php -ErrorAction SilentlyContinue
$phpPath = if ($phpCmd) { $phpCmd.Source } else { "php.exe" }

Write-Host "Mendaftarkan Windows Task Scheduler untuk Laravel..." -ForegroundColor Cyan
Write-Host "Lokasi Frontend : $frontendDir"
Write-Host "Binary PHP      : $phpPath"

$action = New-ScheduledTaskAction `
    -Execute $phpPath `
    -Argument "artisan schedule:run" `
    -WorkingDirectory $frontendDir

# Pemicu: Berjalan setiap 1 menit terus menerus (indefinitely)
$trigger = New-ScheduledTaskTrigger `
    -Once `
    -At (Get-Date) `
    -RepetitionInterval (New-TimeSpan -Minutes 1)

$settings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -ExecutionTimeLimit (New-TimeSpan -Hours 2)

try {
    Register-ScheduledTask `
        -TaskName $taskName `
        -Action $action `
        -Trigger $trigger `
        -Settings $settings `
        -Description "Pemicu otomatis Laravel Schedule (Pembersihan Image Check, Reconcile OCR, dan Health Check)" `
        -Force | Out-Null

    Write-Host "`nBERHASIL: Scheduled Task '$taskName' aktif dan berjalan setiap 1 menit!" -ForegroundColor Green
    Write-Host "Task ini akan mengeksekusi 'php artisan check:cleanup-images' setiap hari pukul 02:00 WIB." -ForegroundColor Green
} catch {
    Write-Host "`nGAGAL: Pastikan PowerShell dijalankan sebagai Administrator (Run as Administrator)." -ForegroundColor Red
    Write-Host "Pesan Error: $($_.Exception.Message)" -ForegroundColor Red
}
