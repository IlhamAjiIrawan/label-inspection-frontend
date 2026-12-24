<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheckingSession;
use App\Models\Reference;
use App\Services\ActiveReferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /**
     * Dapatkan statistik ringkasan operasional dashboard untuk user saat ini.
     *
     * GET /api/dashboard/stats
     */
    public function stats(Request $request)
    {
        $user = $request->user();
        $uid = $user->id;
        $tz = 'Asia/Jakarta';
        // Batas "hari ini" mengikuti jam kerja pabrik (WIB), bukan UTC.
        $startOfDay = Carbon::now($tz)->startOfDay()->setTimezone(config('app.timezone'));

        // 1. Acuan Aktif (Active Reference) per-user (auto-default ke terbaru global bila baru login)
        $activeRef = ActiveReferenceService::resolveActiveRowForUser($uid);

        $activeReferenceData = null;
        if ($activeRef) {
            $setKey = ActiveReferenceService::effectiveKeyForRow($activeRef);
            $sides = Reference::forSet($setKey)
                ->where('user_id', $activeRef->user_id)
                ->pluck('side')->filter()->unique()->values()->all();
            if (empty($sides) && !empty($activeRef->side)) {
                $sides = [$activeRef->side];
            }
            $activeReferenceData = [
                'id'            => $activeRef->id,
                'name'          => $activeRef->name ?: ($activeRef->template_name ?: 'Acuan tanpa nama'),
                'template_id'   => $activeRef->template_id ?: '-',
                'template_name' => $activeRef->template_name ?: '-',
                'sides'         => $sides,
                'image_url'     => '/api/references/' . $activeRef->id . '/image',
                'updated_at'    => $activeRef->updated_at ? $activeRef->updated_at->toIso8601String() : null,
            ];
        }

        // 2. Statistik Operasional Hari Ini (hanya sesi produksi, pisahkan uji Reference Manual)
        $sessionQuery = CheckingSession::production();
        if ($user->role !== 'admin') {
            $sessionQuery->where('user_id', $uid);
        }
        $todayQuery = (clone $sessionQuery)->where('created_at', '>=', $startOfDay);

        $totalToday = (clone $todayQuery)->count();
        $passToday = (clone $todayQuery)->where('compare_status', 'match')->count();
        $failToday = (clone $todayQuery)->whereIn('compare_status', ['mismatch', 'partial'])->count();
        $pendingToday = max(0, $totalToday - $passToday - $failToday);
        $passRate = ($passToday + $failToday) > 0 ? round(($passToday / ($passToday + $failToday)) * 100, 1) : 0;

        // Total Master Reference terdaftar (per sesi front/back dihitung 1 acuan)
        $totalReferences = Reference::query()
            ->selectRaw("COUNT(DISTINCT COALESCE(NULLIF(session_key, ''), CONCAT('single-', id))) AS c")
            ->value('c');

        // 3. 5 Riwayat Pengecekan Terakhir
        $recentSessions = (clone $sessionQuery)
            ->with(['reference', 'user:id,name,nik'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($s) use ($tz) {
                $verdict = 'PENDING';
                if ($s->compare_status === 'match') {
                    $verdict = 'PASS';
                } elseif (in_array($s->compare_status, ['mismatch', 'partial'], true)) {
                    $verdict = 'FAIL';
                }
                $local = $s->created_at ? $s->created_at->copy()->setTimezone($tz) : null;

                return [
                    'id'               => $s->id,
                    'batch_code'       => $s->batch_code ?: ('SES-' . $s->id),
                    'set_code'         => $s->set_code,
                    'sheet_no'         => (int) ($s->sheet_no ?: 1),
                    'sheet_count'      => (int) ($s->sheet_count ?: 1),
                    'template_id'      => $s->template_id ?: ($s->reference ? $s->reference->template_id : '-'),
                    'created_at'       => $s->created_at ? $s->created_at->toIso8601String() : null,
                    'created_at_date'  => $local ? $local->format('d M Y') : '-',
                    'created_at_time'  => $local ? $local->format('H:i') : '-',
                    'created_at_human' => $local ? $local->locale('id')->diffForHumans() : '-',
                    'reference_name'   => $s->reference
                        ? ($s->reference->name ?: ($s->reference->template_name ?: 'Acuan #' . $s->reference->id))
                        : 'Acuan sudah dihapus',
                    'operator_name'    => $s->user ? $s->user->name : null,
                    'operator_nik'     => $s->user ? $s->user->nik : null,
                    'total_slots'      => $s->total_slots ?: 0,
                    'compare_status'   => $s->compare_status,
                    'compare_summary'  => $s->compare_summary,
                    'verdict'          => $verdict,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => [
                'user'             => [
                    'id'   => $user->id,
                    'name' => $user->name,
                    'nik'  => $user->nik,
                    'role' => $user->role,
                ],
                'active_reference' => $activeReferenceData,
                'today_stats'      => [
                    'total'        => $totalToday,
                    'pass'         => $passToday,
                    'fail'         => $failToday,
                    'pending'      => $pendingToday,
                    'pass_rate'    => $passRate,
                ],
                'total_references' => $totalReferences,
                'recent_sessions'  => $recentSessions,
            ],
        ]);
    }
}
