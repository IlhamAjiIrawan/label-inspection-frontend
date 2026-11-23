<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CheckImageCleanupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CheckImageCleanupController extends Controller
{
    /**
     * Dapatkan statistik penggunaan storage dan retensi gambar saat ini.
     *
     * GET /api/admin/check-images/stats
     */
    public function stats(Request $request, CheckImageCleanupService $service)
    {
        $summary = $service->getStorageUsageSummary();

        // Tambahkan metadata retensi policy
        $summary['check_pass']['retention_days'] = 30;
        $summary['check_failed']['retention_days'] = 90;
        $summary['check_pending']['retention_days'] = 1;
        $summary['reference']['retention_days'] = 'Permanen';

        $recentLogs = \App\Models\StorageCleanupLog::latest()->take(5)->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'summary'     => $summary,
                'recent_logs' => $recentLogs,
                'policies'    => [
                    'pass_days'    => 30,
                    'failed_days'  => 90,
                    'pending_days' => 1,
                    'reference'    => 'never',
                ],
            ],
        ]);
    }

    /**
     * Jalankan pembersihan storage sesuai parameter retensi.
     *
     * POST /api/admin/check-images/cleanup
     */
    public function cleanup(Request $request, CheckImageCleanupService $service)
    {
        $force = (bool) $request->input('force', false);
        $minDays = $force ? 0 : 1;

        $validated = $request->validate([
            'pass_days'    => "nullable|integer|min:{$minDays}|max:3650",
            'failed_days'  => "nullable|integer|min:{$minDays}|max:3650",
            'pending_days' => "nullable|integer|min:{$minDays}|max:365",
            'fastapi_days' => "nullable|integer|min:{$minDays}|max:365",
            'force'        => 'nullable|boolean',
            'dry_run'      => 'nullable|boolean',
            'call_fastapi' => 'nullable|boolean',
        ]);

        $options = [
            'pass_days'    => $validated['pass_days'] ?? 30,
            'failed_days'  => $validated['failed_days'] ?? 90,
            'pending_days' => $validated['pending_days'] ?? 1,
            'fastapi_days' => $validated['fastapi_days'] ?? 7,
            'force'        => $force,
            'dry_run'      => !empty($validated['dry_run']),
            'call_fastapi' => array_key_exists('call_fastapi', $validated) ? (bool) $validated['call_fastapi'] : true,
            'triggered_by' => $request->user()->name ?? 'Admin',
            'record_log'   => true,
        ];

        Log::info('[ADMIN CLEANUP] Permintaan pembersihan storage oleh user #' . $request->user()->id, $options);

        $result = $service->runAll($options);

        // Ambil summary storage terbaru dan riwayat log setelah cleanup
        $updatedSummary = $service->getStorageUsageSummary();
        $recentLogs = \App\Models\StorageCleanupLog::latest()->take(5)->get();

        $prefix = $options['dry_run'] ? '[SIMULASI] ' : '';
        $msg = "{$prefix}Berhasil membersihkan {$result['total_deleted']} file ({$result['total_freed_formatted']} dibebaskan).";

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data'    => [
                'cleanup'     => $result,
                'summary'     => $updatedSummary,
                'recent_logs' => $recentLogs,
            ],
        ]);
    }
}
