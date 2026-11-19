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

        return response()->json([
            'success' => true,
            'data'    => [
                'summary'  => $summary,
                'policies' => [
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
        $validated = $request->validate([
            'pass_days'    => 'nullable|integer|min:0|max:3650',
            'failed_days'  => 'nullable|integer|min:0|max:3650',
            'pending_days' => 'nullable|integer|min:0|max:3650',
            'dry_run'      => 'nullable|boolean',
            'call_fastapi' => 'nullable|boolean',
        ]);

        $options = [
            'pass_days'    => $validated['pass_days'] ?? 30,
            'failed_days'  => $validated['failed_days'] ?? 90,
            'pending_days' => $validated['pending_days'] ?? 1,
            'dry_run'      => !empty($validated['dry_run']),
            'call_fastapi' => array_key_exists('call_fastapi', $validated) ? (bool) $validated['call_fastapi'] : true,
        ];

        Log::info('[ADMIN CLEANUP] Permintaan pembersihan storage oleh user #' . $request->user()->id, $options);

        $result = $service->runAll($options);

        // Ambil summary storage terbaru setelah cleanup
        $updatedSummary = $service->getStorageUsageSummary();

        $prefix = $options['dry_run'] ? '[SIMULASI] ' : '';
        $msg = "{$prefix}Berhasil membersihkan {$result['total_deleted']} file ({$result['total_freed_formatted']} dibebaskan).";

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data'    => [
                'cleanup' => $result,
                'summary' => $updatedSummary,
            ],
        ]);
    }
}
