<?php

namespace App\Console\Commands;

use App\Services\CheckImageCleanupService;
use Illuminate\Console\Command;

class CleanupCheckImages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'check:cleanup-images 
                            {--pass-days=30 : Batas retensi hari untuk check PASS (default: 30 hari)}
                            {--failed-days=90 : Batas retensi hari untuk check FAILED (default: 90 hari)}
                            {--pending-days=1 : Batas retensi hari untuk capture pending menggantung (default: 1 hari)}
                            {--fastapi-days=7 : Batas retensi hari untuk batch dan file OCR di backend FastAPI (default: 7 hari)}
                            {--force : Izinkan retensi 0 hari (bersihkan semua data yang cocok)}
                            {--dry-run : Simulasi pembersihan tanpa menghapus file atau mengubah database}
                            {--skip-fastapi : Jangan panggil endpoint cleanup di backend FastAPI}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan file image hasil check label berdasarkan kebijakan retensi (Pass: 30 hari, Failed: 90 hari, Pending: 1 hari)';

    /**
     * Execute the console command.
     *
     * @param CheckImageCleanupService $cleanupService
     * @return int
     */
    public function handle(CheckImageCleanupService $cleanupService)
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $passDays = (int) $this->option('pass-days');
        $failedDays = (int) $this->option('failed-days');
        $pendingDays = (int) $this->option('pending-days');
        $fastApiDays = (int) ($this->option('fastapi-days') ?: 7);
        $callFastApi = !$this->option('skip-fastapi');

        if (($passDays < 1 || $failedDays < 1 || $pendingDays < 1) && !$force) {
            $this->error('Batas retensi hari harus minimal 1 hari. Gunakan opsi --force jika ingin membersihkan data 0 hari.');
            return 1;
        }

        $this->info('======================================================');
        $this->info('        PEMBERSIHAN FILE IMAGE HASIL CHECK LABEL      ');
        $this->info('======================================================');
        if ($dryRun) {
            $this->warn('MODE: DRY-RUN (Simulasi saja, file & DB tidak akan diubah)');
        } else {
            $this->info('MODE: LIVE (File kadaluarsa akan dihapus secara permanen)');
        }
        $this->line(sprintf('Kebijakan Retensi: PASS >= %d hari | FAILED >= %d hari | PENDING >= %d hari | FASTAPI >= %d hari%s', $passDays, $failedDays, $pendingDays, $fastApiDays, $force ? ' [FORCE ACTIVE]' : ''));
        $this->line('');

        $res = $cleanupService->runAll([
            'pass_days'    => $passDays,
            'failed_days'  => $failedDays,
            'pending_days' => $pendingDays,
            'fastapi_days' => $fastApiDays,
            'force'        => $force,
            'dry_run'      => $dryRun,
            'call_fastapi' => $callFastApi,
            'triggered_by' => 'system_cron',
            'record_log'   => true,
        ]);

        $this->line('Hasil Pembersihan per Kategori:');
        $this->line(sprintf('  - Check PASS   : %d file dihapus (%s dibebaskan)', $res['pass']['total_deleted'], $res['pass']['freed_formatted']));
        $this->line(sprintf('  - Check FAILED : %d file dihapus (%s dibebaskan)', $res['failed']['total_deleted'], $res['failed']['freed_formatted']));
        $this->line(sprintf('  - Check PENDING: %d file dihapus (%s dibebaskan)', $res['pending']['total_deleted'], $res['pending']['freed_formatted']));

        if ($callFastApi && isset($res['fastapi'])) {
            $fa = $res['fastapi'];
            if (!empty($fa['success'])) {
                $faData = $fa['data'] ?? [];
                $batches = $faData['deleted_batches'] ?? 0;
                $files = $faData['deleted_files'] ?? 0;
                $bytes = CheckImageCleanupService::formatBytes($faData['freed_bytes'] ?? 0);
                $this->info(sprintf('  - FastAPI Backend : %d batch (%d file, %s) dibersihkan', $batches, $files, $bytes));
            } else {
                $this->warn('  - FastAPI Backend : Gagal terhubung atau error (' . ($fa['error'] ?? 'unknown') . ')');
            }
        }

        $this->line('');
        $this->info('======================================================');
        $this->info('                 RINGKASAN AKHIR                      ');
        $this->info('======================================================');
        $this->line(sprintf('Total File Dihapus  : %d file', $res['total_deleted']));
        $this->line(sprintf('Total Storage Bebas : %s', $res['total_freed_formatted']));
        $this->line(sprintf('Waktu Selesai       : %s', $res['executed_at']));
        $this->info('======================================================');

        return 0;
    }
}
