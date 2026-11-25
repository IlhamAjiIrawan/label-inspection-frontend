<?php

namespace App\Services;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\Reference;
use GuzzleHttp\Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CheckImageCleanupService
{
    protected $disk;

    public function __construct(?string $disk = null)
    {
        $targetDisk = $disk ?: config('filesystems.captures_disk', 'captures');
        $this->disk = Storage::disk($targetDisk);
    }

    /**
     * Format bytes menjadi representasi manusiawi (B, KB, MB, GB).
     */
    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / pow(1024, $power);

        return round($value, $precision) . ' ' . $units[$power];
    }

    /**
     * Bersihkan capture PASS yang lebih tua dari $days (default: 30 hari).
     */
    public function cleanupPassCaptures(int $days = 30, bool $dryRun = false, bool $force = false): array
    {
        if ($days < 1 && !$force) {
            throw new \InvalidArgumentException('Retensi PASS harus minimal 1 hari. Gunakan opsi force untuk mengabaikan.');
        }

        $cutoff = now()->subDays(max(0, $days));

        $query = CheckCapture::where('created_at', '<=', $cutoff)
            ->whereNull('image_purged_at')
            ->where(function ($q) {
                // Kriteria utama: path berada di folder check-pass
                $q->where('image_path', 'like', 'check-captures/check-pass/%')
                  // Fallback hanya untuk capture legacy yang belum termigrasi
                  ->orWhere(function ($legacy) {
                      $legacy->where('image_path', 'not like', 'check-captures/check-%')
                             ->where(function ($v) {
                                 $v->where('compare_match', true)
                                   ->orWhere('compare_verdict', 'PASS');
                             });
                  });
            });

        $this->excludeActiveSetCaptures($query, $cutoff);

        $res = $this->purgeCaptures($query, 'check-pass', $cutoff, $dryRun);
        $res['threshold_days'] = $days;
        $res['cutoff_date'] = $cutoff->toIso8601String();

        return $res;
    }

    /**
     * Bersihkan capture FAILED yang lebih tua dari $days (default: 90 hari).
     */
    public function cleanupFailedCaptures(int $days = 90, bool $dryRun = false, bool $force = false): array
    {
        if ($days < 1 && !$force) {
            throw new \InvalidArgumentException('Retensi FAILED harus minimal 1 hari. Gunakan opsi force untuk mengabaikan.');
        }

        $cutoff = now()->subDays(max(0, $days));

        $query = CheckCapture::where('created_at', '<=', $cutoff)
            ->whereNull('image_purged_at')
            ->where(function ($q) {
                // Kriteria utama: path berada di folder check-failed
                $q->where('image_path', 'like', 'check-captures/check-failed/%')
                  // Fallback hanya untuk capture legacy yang belum termigrasi
                  ->orWhere(function ($legacy) {
                      $legacy->where('image_path', 'not like', 'check-captures/check-%')
                             ->where(function ($v) {
                                 $v->where('compare_match', false)
                                   ->orWhere('compare_verdict', 'FAIL');
                             });
                  });
            });

        $this->excludeActiveSetCaptures($query, $cutoff);

        $res = $this->purgeCaptures($query, 'check-failed', $cutoff, $dryRun);
        $res['threshold_days'] = $days;
        $res['cutoff_date'] = $cutoff->toIso8601String();

        return $res;
    }

    /**
     * Bersihkan capture PENDING yang menggantung lebih tua dari $days (default: 1 hari).
     * Dilengkapi guard created_at DAN updated_at <= cutoff agar sesi aktif tidak terhapus.
     */
    public function cleanupPendingCaptures(int $days = 1, bool $dryRun = false, bool $force = false): array
    {
        if ($days < 1 && !$force) {
            throw new \InvalidArgumentException('Retensi PENDING harus minimal 1 hari. Gunakan opsi force untuk mengabaikan.');
        }

        $cutoff = now()->subDays(max(0, $days));

        $query = CheckCapture::where('created_at', '<=', $cutoff)
            ->where('updated_at', '<=', $cutoff)
            ->whereNull('image_purged_at')
            ->where(function ($q) {
                // Kriteria utama: path berada di folder check-pending
                $q->where('image_path', 'like', 'check-captures/check-pending/%')
                  // Fallback hanya untuk capture legacy yang belum termigrasi
                  ->orWhere(function ($legacy) {
                      $legacy->where('image_path', 'not like', 'check-captures/check-%')
                             ->where('status', 'pending');
                  });
            });

        $this->excludeActiveSetCaptures($query, $cutoff);

        $res = $this->purgeCaptures($query, 'check-pending', $cutoff, $dryRun);
        $res['threshold_days'] = $days;
        $res['cutoff_date'] = $cutoff->toIso8601String();

        return $res;
    }

    /**
     * Lindungi set multi-lembar yang masih aktif agar pembersihan tidak menghapus
     * sebagian lembar ketika lembar lain pada `set_code` yang sama masih beraktivitas
     * melewati batas $cutoff. Data lama (`set_code` null/kosong) tidak terpengaruh.
     */
    protected function excludeActiveSetCaptures($query, Carbon $cutoff): void
    {
        $activeSetCodes = CheckingSession::whereNotNull('set_code')
            ->where('set_code', '!=', '')
            ->where(function ($q) use ($cutoff) {
                $q->where('updated_at', '>', $cutoff)
                    ->orWhereHas('captures', function ($cq) use ($cutoff) {
                        $cq->where('updated_at', '>', $cutoff);
                    });
            })
            ->distinct()
            ->pluck('set_code')
            ->all();

        if (!empty($activeSetCodes)) {
            $query->whereDoesntHave('session', function ($sq) use ($activeSetCodes) {
                $sq->whereIn('set_code', $activeSetCodes);
            });
        }
    }

    /**
     * Helper internal untuk memproses query capture dan menghapus file fisiknya secara efisien
     * menggunakan chunkById (default: 500 records per batch) dan bulk DB update.
     */
    protected function purgeCaptures($query, string $category, Carbon $cutoff, bool $dryRun, int $chunkSize = 500): array
    {
        $deletedCount = 0;
        $freedBytes = 0;
        $touchedDirs = [];

        $query->chunkById($chunkSize, function ($captures) use (&$deletedCount, &$freedBytes, &$touchedDirs, $dryRun) {
            $purgedIds = [];

            foreach ($captures as $cap) {
                $path = $cap->image_path;

                if ($path && $this->disk->exists($path)) {
                    $size = 0;
                    try {
                        $size = (int) $this->disk->size($path);
                    } catch (\Exception $e) {
                        $size = (int) $cap->filesize;
                    }

                    if (!$dryRun) {
                        try {
                            $this->disk->delete($path);
                            $purgedIds[] = $cap->id;
                            $touchedDirs[] = dirname($path);
                        } catch (\Exception $e) {
                            Log::error("[CLEANUP] Gagal hapus capture #{$cap->id}", ['path' => $path, 'error' => $e->getMessage()]);
                            continue;
                        }
                    }

                    $deletedCount++;
                    $freedBytes += $size;
                } elseif ($path) {
                    // File fisik sudah tidak ada, tandai image_purged_at jika belum
                    if (!$dryRun) {
                        $purgedIds[] = $cap->id;
                    }
                    $deletedCount++;
                }
            }

            // Bulk update untuk chunk ini (1 query per batch alih-alih 500 query individual)
            if (!$dryRun && !empty($purgedIds)) {
                try {
                    CheckCapture::whereIn('id', $purgedIds)->update([
                        'image_purged_at' => now(),
                        'image_path'      => null,
                    ]);
                } catch (\Exception $e) {
                    Log::error('[CLEANUP] Gagal bulk update status purged', [
                        'count' => count($purgedIds),
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        // Hapus folder tanggal/user yang sudah kosong jika real run
        $dirsCleaned = 0;
        $protectedBases = [
            'check-captures',
            'check-captures/check-pass',
            'check-captures/check-failed',
            'check-captures/check-pending',
            'reference',
            'public',
            '.',
            '',
        ];

        if (!$dryRun && !empty($touchedDirs)) {
            $uniqueDirs = array_unique($touchedDirs);
            foreach ($uniqueDirs as $dir) {
                $normDir = trim(str_replace('\\', '/', $dir), '/');
                if (in_array($normDir, $protectedBases, true)) {
                    continue;
                }

                if ($this->disk->exists($normDir)) {
                    $files = $this->disk->allFiles($normDir);
                    if (empty($files)) {
                        try {
                            $this->disk->deleteDirectory($normDir);
                            $dirsCleaned++;

                            // Cek parent (folder tanggal)
                            $parent = trim(str_replace('\\', '/', dirname($normDir)), '/');
                            if (!in_array($parent, $protectedBases, true) && $this->disk->exists($parent)) {
                                if (empty($this->disk->allFiles($parent)) && empty($this->disk->directories($parent))) {
                                    $this->disk->deleteDirectory($parent);
                                    $dirsCleaned++;
                                }
                            }
                        } catch (\Exception $e) {}
                    }
                }
            }
        }

        // Juga sapu sisa file tak bertuan di folder tanggal <= cutoff date
        $orphanFreedBytes = 0;
        $orphanDeletedCount = 0;
        $targetBase = "check-captures/{$category}";
        if ($this->disk->exists($targetBase)) {
            $dateDirs = $this->disk->directories($targetBase);
            $cutoffDateStr = $cutoff->format('Ymd');

            foreach ($dateDirs as $dDir) {
                $dirDate = basename($dDir);
                if (preg_match('/^\d{8}$/', $dirDate) && $dirDate <= $cutoffDateStr) {
                    $files = $this->disk->allFiles($dDir);
                    foreach ($files as $f) {
                        $normPath = str_replace('\\', '/', $f);
                        // Lindungi file yang masih aktif terdaftar di database
                        if (CheckCapture::where('image_path', $normPath)->whereNull('image_purged_at')->exists()) {
                            continue;
                        }

                        $fsize = 0;
                        try { $fsize = (int) $this->disk->size($f); } catch (\Exception $e) {}

                        if (!$dryRun) {
                            try {
                                $this->disk->delete($f);
                            } catch (\Exception $e) {}
                        }
                        $orphanDeletedCount++;
                        $orphanFreedBytes += $fsize;
                    }

                    if (!$dryRun) {
                        try {
                            $normDDir = trim(str_replace('\\', '/', $dDir), '/');
                            if (!in_array($normDDir, $protectedBases, true) && empty($this->disk->allFiles($normDDir))) {
                                $this->disk->deleteDirectory($normDDir);
                                $dirsCleaned++;
                            }
                        } catch (\Exception $e) {}
                    }
                }
            }
        }

        $totalDeleted = $deletedCount + $orphanDeletedCount;
        $totalBytes = $freedBytes + $orphanFreedBytes;

        return [
            'category'          => $category,
            'dry_run'           => $dryRun,
            'deleted_records'   => $deletedCount,
            'orphan_files'      => $orphanDeletedCount,
            'total_deleted'     => $totalDeleted,
            'freed_bytes'       => $totalBytes,
            'freed_formatted'   => self::formatBytes($totalBytes),
            'dirs_cleaned'      => $dirsCleaned,
        ];
    }

    /**
     * Panggil FastAPI DELETE /api/check/cleanup untuk membersihkan folder batch di backend.
     * Default retensi: 7 hari.
     */
    public function cleanupFastApi(int $days = 7, bool $dryRun = false): array
    {
        $configuredUrl = config('services.check_cleanup.url')
            ?: config('services.check_ocr.cleanup_url');

        if (!$configuredUrl) {
            // Derivasi dari base URL check
            $base = config('services.check_ocr.ocr_url') ?: 'http://127.0.0.1:9000/api/check/process';
            $parsed = parse_url($base);
            $scheme = $parsed['scheme'] ?? 'http';
            $host = $parsed['host'] ?? '127.0.0.1';
            $port = isset($parsed['port']) ? ':' . $parsed['port'] : ':9000';
            $configuredUrl = "{$scheme}://{$host}{$port}/api/check/cleanup";
        }

        $apiKey = config('services.check_ocr.api_key')
            ?: config('services.check_external.api_key')
            ?: 'dev-local-key';

        try {
            $client = new Client(['timeout' => 15, 'http_errors' => false]);
            $response = $client->delete($configuredUrl, [
                'headers' => [
                    'X-API-Key' => $apiKey,
                    'Accept'    => 'application/json',
                ],
                'query' => [
                    'days'    => $days,
                    'dry_run' => $dryRun ? 'true' : 'false',
                ],
            ]);

            $status = $response->getStatusCode();
            $body = json_decode((string) $response->getBody(), true);

            if ($status >= 200 && $status < 300 && is_array($body)) {
                return [
                    'success'      => true,
                    'status_code'  => $status,
                    'data'         => $body,
                ];
            }

            return [
                'success'     => false,
                'status_code' => $status,
                'error'       => $body['message'] ?? 'FastAPI cleanup returned non-200',
            ];
        } catch (\Exception $e) {
            Log::warning('[CLEANUP] FastAPI cleanup request failed', ['error' => $e->getMessage()]);
            return [
                'success' => false,
                'error'   => $e->getMessage(),
            ];
        }
    }

    /**
     * Jalankan seluruh siklus retensi dan pembersihan.
     */
    public function runAll(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $force = (bool) ($options['force'] ?? false);
        $passDays = (int) ($options['pass_days'] ?? 30);
        $failedDays = (int) ($options['failed_days'] ?? 90);
        $pendingDays = (int) ($options['pending_days'] ?? 1);
        $fastApiDays = (int) ($options['fastapi_days'] ?? 7);
        $callFastApi = (bool) ($options['call_fastapi'] ?? true);

        $passRes = $this->cleanupPassCaptures($passDays, $dryRun, $force);
        $failedRes = $this->cleanupFailedCaptures($failedDays, $dryRun, $force);
        $pendingRes = $this->cleanupPendingCaptures($pendingDays, $dryRun, $force);

        $fastApiRes = null;
        if ($callFastApi) {
            $fastApiRes = $this->cleanupFastApi($fastApiDays, $dryRun);
        }

        $totalDeleted = $passRes['total_deleted'] + $failedRes['total_deleted'] + $pendingRes['total_deleted'];
        $totalBytes = $passRes['freed_bytes'] + $failedRes['freed_bytes'] + $pendingRes['freed_bytes'];

        $result = [
            'dry_run'           => $dryRun,
            'pass'              => $passRes,
            'failed'            => $failedRes,
            'pending'           => $pendingRes,
            'fastapi'           => $fastApiRes,
            'total_deleted'     => $totalDeleted,
            'total_freed_bytes' => $totalBytes,
            'total_freed_formatted' => self::formatBytes($totalBytes),
            'executed_at'       => now()->toIso8601String(),
        ];

        Log::info('[CLEANUP] Check Image Cleanup executed', [
            'dry_run'       => $dryRun,
            'total_deleted' => $totalDeleted,
            'freed_bytes'   => $totalBytes,
        ]);

        $recordLog = array_key_exists('record_log', $options) ? (bool) $options['record_log'] : true;
        if ($recordLog) {
            try {
                \App\Models\StorageCleanupLog::create([
                    'triggered_by'    => $options['triggered_by'] ?? 'system_cron',
                    'category'        => 'all',
                    'pass_deleted'    => $passRes['total_deleted'] ?? 0,
                    'failed_deleted'  => $failedRes['total_deleted'] ?? 0,
                    'pending_deleted' => $pendingRes['total_deleted'] ?? 0,
                    'total_deleted'   => $totalDeleted,
                    'freed_bytes'     => $totalBytes,
                    'freed_formatted' => self::formatBytes($totalBytes),
                    'dry_run'         => $dryRun,
                    'status'          => $dryRun ? 'simulated' : 'success',
                    'message'         => ($dryRun ? '[SIMULASI] ' : '') . "Dibersihkan {$totalDeleted} file (" . self::formatBytes($totalBytes) . ')',
                    'details'         => $result,
                ]);
            } catch (\Exception $e) {
                Log::warning('[CLEANUP LOG] Gagal mencatat log pembersihan: ' . $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Ambil ringkasan penggunaan penyimpanan gambar saat ini.
     */
    public function getStorageUsageSummary(): array
    {
        $categories = [
            'check_pass'    => 'check-captures/check-pass',
            'check_failed'  => 'check-captures/check-failed',
            'check_pending' => 'check-captures/check-pending',
            'reference'     => 'reference',
        ];

        $summary = [];
        $grandTotalBytes = 0;
        $grandTotalFiles = 0;

        foreach ($categories as $key => $folder) {
            $files = $this->disk->exists($folder) ? $this->disk->allFiles($folder) : [];
            $count = count($files);
            $bytes = 0;

            foreach ($files as $file) {
                try {
                    $bytes += (int) $this->disk->size($file);
                } catch (\Exception $e) {}
            }

            $grandTotalBytes += $bytes;
            $grandTotalFiles += $count;

            $summary[$key] = [
                'count'     => $count,
                'bytes'     => $bytes,
                'formatted' => self::formatBytes($bytes),
            ];
        }

        $summary['total'] = [
            'count'     => $grandTotalFiles,
            'bytes'     => $grandTotalBytes,
            'formatted' => self::formatBytes($grandTotalBytes),
        ];

        $summary['purged_captures_count'] = CheckCapture::whereNotNull('image_purged_at')->count();
        $summary['active_captures_count'] = CheckCapture::whereNull('image_purged_at')->whereNotNull('image_path')->count();

        // Kapasitas disk fisik (Fase I3)
        $diskName = config('filesystems.captures_disk', 'captures');
        $diskRoot = config("filesystems.disks.{$diskName}.root") ?: storage_path('app');
        $totalDisk = @disk_total_space($diskRoot);
        $freeDisk = @disk_free_space($diskRoot);
        if ($totalDisk !== false && $freeDisk !== false && $totalDisk > 0) {
            $usedDisk = $totalDisk - $freeDisk;
            $usedPercent = round(($usedDisk / $totalDisk) * 100, 1);
            $summary['disk_capacity'] = [
                'total_bytes'      => (int) $totalDisk,
                'free_bytes'       => (int) $freeDisk,
                'used_bytes'       => (int) $usedDisk,
                'used_percent'     => $usedPercent,
                'total_formatted'  => self::formatBytes((int) $totalDisk),
                'free_formatted'   => self::formatBytes((int) $freeDisk),
                'used_formatted'   => self::formatBytes((int) $usedDisk),
                'alert_level'      => $usedPercent >= 90 ? 'critical' : ($usedPercent >= 80 ? 'warning' : 'normal'),
            ];
        }

        return $summary;
    }
}
