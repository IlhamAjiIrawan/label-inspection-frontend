@echo off
rem ==============================================================================
rem run-scheduler.bat — Pemicu Scheduler Laravel untuk Windows Task Scheduler
rem ==============================================================================
cd /d "%~dp0\.."
php artisan schedule:run >> "storage\logs\scheduler.log" 2>&1
