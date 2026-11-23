<?php

namespace App\Console\Commands;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Services\CheckStoragePath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class MigrateStorageLayout extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'storage:migrate-layout 
                            {--dry-run : Simulasi migrasi tanpa memindahkan file atau mengubah database}
                            {--delete-orphans : Hapus file fisik lama di references/ dan check-captures/ yang tidak punya record di database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrasi struktur direktori penyimpanan reference dan check-captures ke layout baru';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $dryRun = (bool) $this->option('dry-run');
        $deleteOrphans = (bool) $this->option('delete-orphans');
        $disk = Storage::disk(config('filesystems.captures_disk', 'captures'));

        $this->info('======================================================');
        $this->info('       MIGRASI LAYOUT PENYIMPANAN IMAGE (CHECK & REF) ');
        $this->info('======================================================');
        if ($dryRun) {
            $this->warn('MODE: DRY-RUN (Simulasi saja, disk & DB tidak akan diubah)');
        } else {
            $this->info('MODE: LIVE (Perubahan fisik file & database akan diterapkan)');
        }
        $this->line('');

        $stats = [
            'ref_scanned'   => 0,
            'ref_migrated'  => 0,
            'ref_missing'   => 0,
            'ref_already'   => 0,
            'cap_scanned'   => 0,
            'cap_migrated'  => 0,
            'cap_missing'   => 0,
            'cap_already'   => 0,
            'dirs_cleaned'  => 0,
            'orphans_found' => 0,
            'orphans_deleted' => 0,
        ];

        // -----------------------------------------------------------------
        // BAGIAN 1: Migrasi Tabel & File References
        // -----------------------------------------------------------------
        $this->info('--- [1/2] Memproses Reference Records ---');

        $references = Reference::all();
        foreach ($references as $ref) {
            $stats['ref_scanned']++;
            $currentPath = $ref->image_path;

            // Jika sudah di format baru: reference/{YYYYMMDD}/{id}/...
            if (!empty($currentPath) && preg_match('#^reference/\d{8}/\d+/#', $currentPath)) {
                $stats['ref_already']++;
                continue;
            }

            if (empty($currentPath)) {
                continue;
            }

            $date = $ref->created_at ? $ref->created_at->format('Ymd') : now()->format('Ymd');
            $side = in_array(strtolower((string) $ref->side), ['front', 'back', 'single'], true)
                ? strtolower((string) $ref->side)
                : 'single';
            $slot = ($side === 'back') ? 2 : 1;
            $ext = pathinfo($currentPath, PATHINFO_EXTENSION) ?: 'jpg';

            $newPath = CheckStoragePath::referenceRelativePath(
                $ref->id,
                $date,
                $ref->session_key,
                $side,
                $slot,
                $ext
            );

            if ($currentPath === $newPath) {
                $stats['ref_already']++;
                continue;
            }

            if ($disk->exists($currentPath)) {
                if ($dryRun) {
                    $this->line("  [DRY-RUN] Ref #{$ref->id}: {$currentPath} -> {$newPath}");
                    $stats['ref_migrated']++;
                } else {
                    $targetDir = dirname($newPath);
                    if (!$disk->exists($targetDir)) {
                        $disk->makeDirectory($targetDir);
                    }

                    $moved = $disk->move($currentPath, $newPath);
                    if ($moved) {
                        $ref->update(['image_path' => $newPath]);
                        $this->info("  [MOVED] Ref #{$ref->id}: {$currentPath} -> {$newPath}");
                        $stats['ref_migrated']++;
                    } else {
                        $this->error("  [FAILED] Ref #{$ref->id}: Gagal memindahkan {$currentPath}");
                    }
                }
            } else {
                // File di currentPath tidak ada, cek apakah sudah pernah dipindah ke newPath
                if ($disk->exists($newPath)) {
                    if (!$dryRun) {
                        $ref->update(['image_path' => $newPath]);
                    }
                    $this->line("  [SYNC] Ref #{$ref->id}: File sudah berada di target, image_path diperbarui.");
                    $stats['ref_already']++;
                } else {
                    $this->warn("  [MISSING] Ref #{$ref->id}: File {$currentPath} tidak ada di disk.");
                    $stats['ref_missing']++;
                }
            }
        }

        $this->line('');

        // -----------------------------------------------------------------
        // BAGIAN 2: Migrasi Tabel & File Check Captures
        // -----------------------------------------------------------------
        $this->info('--- [2/2] Memproses Check Capture Records ---');

        $captures = CheckCapture::with('session')->get();
        foreach ($captures as $cap) {
            $stats['cap_scanned']++;
            $currentPath = $cap->image_path;

            // Jika sudah di format baru: check-captures/check-(pass|failed|pending)/{YYYYMMDD}/{userId}/...
            if (!empty($currentPath) && preg_match('#^check-captures/check-(pass|failed|pending)/\d{8}/\d+/#', $currentPath)) {
                $stats['cap_already']++;
                continue;
            }

            if (empty($currentPath)) {
                continue;
            }

            // Tentukan verdict untuk capture ini
            $verdict = 'failed';
            if ($cap->compare_match === true || $cap->compare_match === 1) {
                $verdict = 'pass';
            } elseif (!empty($cap->compare_verdict)) {
                $verdict = CheckStoragePath::normalizeVerdict($cap->compare_verdict);
            } elseif ($cap->session) {
                if ($cap->session->compare_status === 'match') {
                    $verdict = 'pass';
                } elseif (in_array($cap->session->compare_status, ['mismatch', 'partial'], true)) {
                    $verdict = 'failed';
                } elseif ($cap->session->status === 'success') {
                    $verdict = 'pass';
                } elseif ($cap->session->status === 'failed') {
                    $verdict = 'failed';
                } elseif ($cap->status === 'pending') {
                    $verdict = 'pending';
                }
            } elseif ($cap->status === 'pending') {
                $verdict = 'pending';
            }

            $date = $cap->created_at ? $cap->created_at->format('Ymd') : now()->format('Ymd');
            $userId = $cap->user_id;
            $refId = $cap->reference_id ?: 0;
            $sessionId = $cap->checking_session_id;
            $slotNumber = $cap->slot_number;
            $ext = pathinfo($currentPath, PATHINFO_EXTENSION) ?: 'jpg';

            if ($verdict === 'pending') {
                $newPath = CheckStoragePath::checkPendingRelativePath($userId, $refId, $sessionId, $slotNumber, $ext, $date);
            } else {
                $newPath = CheckStoragePath::checkVerdictRelativePath($verdict, $userId, $refId, $sessionId, $slotNumber, $ext, $date);
            }

            if ($currentPath === $newPath) {
                $stats['cap_already']++;
                continue;
            }

            if ($disk->exists($currentPath)) {
                if ($dryRun) {
                    $this->line("  [DRY-RUN] Capture #{$cap->id} [{$verdict}]: {$currentPath} -> {$newPath}");
                    $stats['cap_migrated']++;
                } else {
                    $targetDir = dirname($newPath);
                    if (!$disk->exists($targetDir)) {
                        $disk->makeDirectory($targetDir);
                    }

                    $moved = $disk->move($currentPath, $newPath);
                    if ($moved) {
                        $cap->update([
                            'image_path'      => $newPath,
                            'filename_stored' => basename($newPath),
                        ]);
                        $this->info("  [MOVED] Capture #{$cap->id} [{$verdict}]: {$currentPath} -> {$newPath}");
                        $stats['cap_migrated']++;
                    } else {
                        $this->error("  [FAILED] Capture #{$cap->id}: Gagal memindahkan {$currentPath}");
                    }
                }
            } else {
                if ($disk->exists($newPath)) {
                    if (!$dryRun) {
                        $cap->update([
                            'image_path'      => $newPath,
                            'filename_stored' => basename($newPath),
                        ]);
                    }
                    $this->line("  [SYNC] Capture #{$cap->id}: File sudah berada di target, DB diperbarui.");
                    $stats['cap_already']++;
                } else {
                    $this->warn("  [MISSING] Capture #{$cap->id}: File {$currentPath} tidak ada di disk.");
                    $stats['cap_missing']++;
                }
            }
        }

        $this->line('');

        // -----------------------------------------------------------------
        // BAGIAN 3: Deteksi / Cleanup File Orphan & Folder Kosong
        // -----------------------------------------------------------------
        $this->info('--- [3/3] Memeriksa Sisa Direktori Lama & Orphan Files ---');

        // Cek folder lama: references/
        if ($disk->exists('references')) {
            $refFiles = $disk->allFiles('references');
            if (empty($refFiles)) {
                if (!$dryRun) {
                    $disk->deleteDirectory('references');
                    $this->info("  [CLEANED] Direktori lama 'references/' kosong telah dihapus.");
                    $stats['dirs_cleaned']++;
                } else {
                    $this->line("  [DRY-RUN] Direktori lama 'references/' kosong akan dihapus.");
                }
            } else {
                $this->warn("  [ORPHAN] Ditemukan " . count($refFiles) . " file tersisa di 'references/'.");
                $stats['orphans_found'] += count($refFiles);
                if ($deleteOrphans) {
                    if (!$dryRun) {
                        foreach ($refFiles as $rf) {
                            $disk->delete($rf);
                        }
                        $disk->deleteDirectory('references');
                        $this->info("  [DELETED] File orphan di 'references/' berhasil dibersihkan.");
                        $stats['orphans_deleted'] += count($refFiles);
                        $stats['dirs_cleaned']++;
                    } else {
                        $this->line("  [DRY-RUN] " . count($refFiles) . " file orphan di 'references/' akan dihapus.");
                    }
                }
            }
        }

        // Cek subdirektori legacy di check-captures/{userId}/{sessionId}
        if ($disk->exists('check-captures')) {
            $topDirs = $disk->directories('check-captures');
            foreach ($topDirs as $topDir) {
                $topName = basename($topDir);
                // Hanya periksa folder legacy (numeric userId, bukan check-pass/check-failed/check-pending)
                if (!in_array($topName, ['check-pass', 'check-failed', 'check-pending'], true) && is_numeric($topName)) {
                    $sessionDirs = $disk->directories($topDir);
                    foreach ($sessionDirs as $sDir) {
                        $files = $disk->allFiles($sDir);
                        if (empty($files)) {
                            if (!$dryRun) {
                                $disk->deleteDirectory($sDir);
                                $stats['dirs_cleaned']++;
                            }
                        } else {
                            $stats['orphans_found'] += count($files);
                            $this->warn("  [ORPHAN] Ditemukan " . count($files) . " file tersisa di '{$sDir}'.");
                            if ($deleteOrphans) {
                                if (!$dryRun) {
                                    $disk->deleteDirectory($sDir);
                                    $stats['orphans_deleted'] += count($files);
                                    $stats['dirs_cleaned']++;
                                } else {
                                    $this->line("  [DRY-RUN] Direktori orphan '{$sDir}' akan dihapus.");
                                }
                            }
                        }
                    }

                    // Jika folder user sudah kosong
                    if (!$dryRun && empty($disk->allFiles($topDir)) && empty($disk->directories($topDir))) {
                        $disk->deleteDirectory($topDir);
                        $stats['dirs_cleaned']++;
                    }
                }
            }
        }

        $this->line('');
        $this->info('======================================================');
        $this->info('                 RINGKASAN MIGRASI                    ');
        $this->info('======================================================');
        $this->line(sprintf('Mode                 : %s', $dryRun ? 'DRY-RUN (Simulasi)' : 'LIVE'));
        $this->line(sprintf('References Diperiksa : %d', $stats['ref_scanned']));
        $this->line(sprintf('References Dimigrasi : %d', $stats['ref_migrated']));
        $this->line(sprintf('References Sesuai    : %d', $stats['ref_already']));
        $this->line(sprintf('References Missing   : %d', $stats['ref_missing']));
        $this->line(sprintf('Captures Diperiksa   : %d', $stats['cap_scanned']));
        $this->line(sprintf('Captures Dimigrasi   : %d', $stats['cap_migrated']));
        $this->line(sprintf('Captures Sesuai      : %d', $stats['cap_already']));
        $this->line(sprintf('Captures Missing     : %d', $stats['cap_missing']));
        $this->line(sprintf('Folder Lama Dibersih : %d', $stats['dirs_cleaned']));
        $this->line(sprintf('File Orphan Ditemukan: %d', $stats['orphans_found']));
        if ($deleteOrphans) {
            $this->line(sprintf('File Orphan Dihapus  : %d', $stats['orphans_deleted']));
        }
        $this->info('======================================================');

        Log::info('[STORAGE MIGRATE] Migration finished', array_merge($stats, ['dry_run' => $dryRun]));

        return 0;
    }
}
