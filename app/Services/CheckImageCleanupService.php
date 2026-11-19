<?php

namespace App\Services;

use App\Models\CheckCapture;
use App\Models\Reference;
use GuzzleHttp\Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CheckImageCleanupService
{
    protected $disk;

    public function __construct()
    {
        $this->disk = Storage::disk('local');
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
    public function cleanupPassCaptures(int $days = 30, bool $dryRun = false): array
    {
        $cutoff = now()->subDays(max(0, $days));

        $query = CheckCapture::where('created_at', '<=', $cutoff)
            ->whereNull('image_purged_at')
            ->where(function ($q) {
                $q->where('image_path', 'like', 'check-captures/check-pass/%')
                  ->orWhere('compare_match', true)
                  ->orWhere('compare_verdict', 'PASS');
            });

        $res = $this->purgeCaptures($query, 'check-pass', $cutoff, $dryRun);
        $res['threshold_days'] = $days;
        $res['cutoff_date'] = $cutoff->toIso8601String();

        return $res;
    }

    /**
     * Bersihkan capture FAILED yang lebih tua dari $days (default: 90 hari).
     */
    public function cleanupFailedCaptures(int $days = 90, bool $dryRun = false): array
    {
        $cutoff = now()->subDays(max(0, $days));

        $query = CheckCapture::where('created_at', '<=', $cutoff)
            ->whereNull('image_purged_at')
            ->where(function ($q) {
                $q->where('image_path', 'like', 'check-captures/check-failed/%')
                  ->orWhere('compare_match', false)
                  ->orWhere('compare_verdict', 'FAIL');
            });

        $res = $this->purgeCaptures($query, 'check-failed', $cutoff, $dryRun);
        $res['threshold_days'] = $days;
        $res['cutoff_date'] = $cutoff->toIso8601String();

        return $res;
    }

    /**
     * Bersihkan capture PENDING yang menggantung lebih tua dari $days (default: 1 hari).
     */
    public function cleanupPendingCaptures(int $days = 1, bool $dryRun = false): array
    {
        $cutoff = now()->subDays(max(0, $days));

        $query = CheckCapture::where('created_at', '<=', $cutoff)
            ->whereNull('image_purged_at')
            ->where(function ($q) {
                $q->where('image_path', 'like', 'check-captures/check-pending/%')
                  ->orWhere('status', 'pending');
            });

        $res = $this->purgeCaptures($query, 'check-pending', $cutoff, $dryRun);
        $res['threshold_days'] = $days;
        $res['cutoff_date'] = $cutoff->toIso8601String();

        return $res;
    }

    /**
     * Helper internal untuk memproses query capture dan menghapus file fisiknya.
     */
    protected function purgeCaptures($query, string $category, Carbon $cutoff, bool $dryRun): array
    {
        $deletedCount = 0;
        $freedBytes = 0;
        $captures = $query->get();

        $touchedDirs = [];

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
                        $cap->update([
                            'image_purged_at' => now(),
                            'image_path'      => null,
                        ]);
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
                    $cap->update([
                        'image_purged_at' => now(),
                        'image_path'      => null,
                    ]);
                }
                $deletedCount++;
            }
        }

        // Hapus folder tanggal/user yang sudah kosong jika real run
        $dirsCleaned = 0;
        if (!$dryRun && !empty($touchedDirs)) {
            $uniqueDirs = array_unique($touchedDirs);
            foreach ($uniqueDirs as $dir) {
                if ($this->disk->exists($dir)) {
                    $files = $this->disk->allFiles($dir);
                    if (empty($files)) {
                        try {
                            $this->disk->deleteDirectory($dir);
                            $dirsCleaned++;
                            // Cek parent (folder tanggal)
                            $parent = dirname($dir);
                            if ($this->disk->exists($parent) && empty($this->disk->allFiles($parent)) && empty($this->disk->directories($parent))) {
                                $this->disk->deleteDirectory($parent);
                                $dirsCleaned++;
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
                            $this->disk->deleteDirectory($dDir);
                            $dirsCleaned++;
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
     */
    public function cleanupFastApi(int $days = 30, bool $dryRun = false): array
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
        $passDays = (int) ($options['pass_days'] ?? 30);
        $failedDays = (int) ($options['failed_days'] ?? 90);
        $pendingDays = (int) ($options['pending_days'] ?? 1);
        $callFastApi = (bool) ($options['call_fastapi'] ?? true);

        $passRes = $this->cleanupPassCaptures($passDays, $dryRun);
        $failedRes = $this->cleanupFailedCaptures($failedDays, $dryRun);
        $pendingRes = $this->cleanupPendingCaptures($pendingDays, $dryRun);

        $fastApiRes = null;
        if ($callFastApi) {
            $fastApiRes = $this->cleanupFastApi($passDays, $dryRun);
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

        return $summary;
    }
}
