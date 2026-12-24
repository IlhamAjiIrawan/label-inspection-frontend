<?php

namespace App\Services;

use App\Models\CheckCapture;
use App\Models\CheckingSession;
use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Layanan sinkronisasi & persistensi hasil OCR Check Label (PUSH webhook & PULL fallback).
 *
 * Mencegah duplikasi logika antara CheckOcrCallbackController (PUSH) dan
 * CheckCaptureController::show() (PULL fallback saat webhook terlewat/gagal),
 * sekaligus menyamakan verifikasi HMAC terhadap serializer Python FastAPI.
 */
class CheckOcrSyncService
{
    /**
     * Verifikasi X-Signature HMAC-SHA256 secara timing-safe terhadap payload JSON Python.
     *
     * @return array{valid: bool, expected: ?string, canonical: ?string}
     */
    public static function verifyHmacSignature(
        Request $request,
        ?string $strippedSig,
        ?string $timestamp,
        array $allowedSecrets
    ): array {
        if (empty($strippedSig) || empty($allowedSecrets)) {
            return ['valid' => false, 'expected' => null, 'canonical' => null];
        }

        $payloadRaw = $request->getContent();
        $payloadArray = $request->all();

        $canonicalWithZero = null;
        $canonicalNoZero = null;
        if (!empty($payloadArray)) {
            $sorted = $payloadArray;
            $sortRec = function (&$arr) use (&$sortRec) {
                if (!is_array($arr)) {
                    return;
                }
                ksort($arr);
                foreach ($arr as &$v) {
                    if (is_array($v)) {
                        $sortRec($v);
                    }
                }
            };
            $sortRec($sorted);
            $canonicalWithZero = json_encode(
                $sorted,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
            );
            $canonicalNoZero = json_encode(
                $sorted,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }

        // FastAPI routers/check.py meneruskan string JSON ke sign_payload(), menghasilkan json_dumps(str).
        $encodedRawStr = ($payloadRaw !== '')
            ? json_encode($payloadRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        foreach ($allowedSecrets as $s) {
            if (empty($s) || $s === 'change-me-64-char-secret-for-hmac') {
                continue;
            }
            $candidates = [];
            foreach (array_unique(array_filter([$canonicalWithZero, $canonicalNoZero])) as $cj) {
                if (!empty($timestamp)) {
                    $candidates[] = hash_hmac('sha256', $timestamp . '.' . $cj, $s);
                }
                $candidates[] = hash_hmac('sha256', $cj . ($timestamp ?? ''), $s);
                $candidates[] = hash_hmac('sha256', $cj, $s);
            }
            if ($encodedRawStr !== null && !empty($timestamp)) {
                $candidates[] = hash_hmac('sha256', $timestamp . '.' . $encodedRawStr, $s);
            }
            $candidates[] = hash_hmac('sha256', $payloadRaw . ($timestamp ?? ''), $s);
            $candidates[] = hash_hmac('sha256', $payloadRaw, $s);

            foreach ($candidates as $cand) {
                if (hash_equals($cand, $strippedSig)) {
                    return [
                        'valid'     => true,
                        'expected'  => $cand,
                        'canonical' => $canonicalWithZero ?? $canonicalNoZero,
                    ];
                }
            }
        }

        return [
            'valid'     => false,
            'expected'  => null,
            'canonical' => $canonicalWithZero ?? $canonicalNoZero,
        ];
    }

    /**
     * Persist 1 slot OCR + similarity ke check_captures + Cache (idempoten, aman untuk PUSH & PULL).
     */
    public static function persistSlotPayload(
        CheckingSession $session,
        array $payload,
        ?CheckCapture $existingCapture = null
    ): ?CheckCapture {
        $batch = $session->batch_code;
        $slot = (int) ($payload['slot'] ?? 0);
        if ($slot <= 0) {
            return null;
        }

        $capture = $existingCapture ?: CheckCapture::where('checking_session_id', $session->id)
            ->where('slot_number', $slot)
            ->first();

        $cleaned = $payload['cleaned_text'] ?? '';
        $isEmpty = (bool) ($payload['is_empty'] ?? false);
        $status = (string) ($payload['status'] ?? 'success');

        if ($capture && empty($capture->manual_corrected)) {
            $ocrStatus = $isEmpty ? 'empty' : ($status === 'success' ? 'success' : $status);
            if ($ocrStatus === 'pending') {
                $ocrStatus = 'success';
            }
            $sim = (isset($payload['similarity']) && is_array($payload['similarity'])) ? $payload['similarity'] : null;
            $iconFields = CheckCapture::extractIconDbFields(
                $payload['icon_summary'] ?? null,
                $payload['visual_checks'] ?? null,
                $sim
            );

            $errRaw = $payload['error'] ?? ($isEmpty ? ($payload['empty_reason'] ?? null) : null);
            $errMsg = is_string($errRaw) ? Str::limit($errRaw, 1000, '') : null;

            $capture->update([
                'cleaned_text'            => $cleaned,
                'raw_text'                => $payload['raw_text'] ?? null,
                'ocr_status'              => $ocrStatus,
                'ocr_engine'              => $payload['engine'] ?? ($capture->ocr_engine ?: 'tesseract'),
                'ocr_det_model'           => $payload['det_model'] ?? $capture->ocr_det_model,
                'ocr_rec_model'           => $payload['rec_model'] ?? $capture->ocr_rec_model,
                'processing_time_seconds' => isset($payload['processing_time_seconds']) && is_numeric($payload['processing_time_seconds'])
                    ? round((float) $payload['processing_time_seconds'], 3)
                    : $capture->processing_time_seconds,
                'ocr_confidence'          => isset($payload['ocr_confidence']) && is_numeric($payload['ocr_confidence'])
                    ? round((float) $payload['ocr_confidence'], 4)
                    : $capture->ocr_confidence,
                'ocr_timings_json'        => (isset($payload['timings']) && is_array($payload['timings']))
                    ? $payload['timings']
                    : $capture->ocr_timings_json,
                'icon_labels_text'        => $iconFields['icon_labels_text'] ?? $capture->icon_labels_text,
                'icon_count'              => $iconFields['icon_count'] ?? $capture->icon_count,
                'icon_match'              => $iconFields['icon_match'] ?? $capture->icon_match,
                'icon_score'              => $iconFields['icon_score'] ?? $capture->icon_score,
                'icon_summary_json'       => $iconFields['icon_summary_json'] ?? $capture->icon_summary_json,
                'visual_checks_json'      => $iconFields['visual_checks_json'] ?? $capture->visual_checks_json,
                'error_message'           => $errMsg,
                'status'                  => 'processed',
            ]);

            try {
                if (is_array($sim) && isset($sim['verdict'])) {
                    $geminiForDb = (isset($sim['gemini_diffs']) && is_array($sim['gemini_diffs']))
                        ? array_values(array_slice($sim['gemini_diffs'], 0, 50))
                        : null;
                    $totalForDb = $sim['total_diffs'] ?? ($geminiForDb !== null ? count($geminiForDb) : null);
                    if ($totalForDb === null && isset($sim['diff_details']) && is_array($sim['diff_details'])) {
                        $totalForDb = count($sim['diff_details']);
                    }
                    $capture->update([
                        'compare_engine'      => isset($sim['compare_engine']) ? Str::limit((string) $sim['compare_engine'], 20, '') : 'difflib',
                        'compare_version'     => isset($sim['version']) ? Str::limit((string) $sim['version'], 20, '') : null,
                        'compare_verdict'     => $sim['verdict'] ?? null,
                        'compare_score'       => $sim['score'] ?? null,
                        'critical_diff_count' => $sim['critical_count'] ?? null,
                        'minor_diff_count'    => $sim['minor_count'] ?? null,
                        'total_diffs'         => $totalForDb,
                        'gemini_diffs_json'   => $geminiForDb,
                    ]);
                }
            } catch (\Exception $e) {
                Log::warning('[CHECK CALLBACK] gemini audit persist skipped (migration?)', [
                    'batch' => $batch,
                    'slot'  => $slot,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Update slot & batch cache untuk polling UI browser
        $cacheKey = 'check:ocr:result:' . $batch . ':' . $slot;
        Cache::put($cacheKey, [
            'batch_code'              => $batch,
            'slot'                    => $slot,
            'cleaned_text'            => $cleaned,
            'raw_text'                => $payload['raw_text'] ?? '',
            'is_empty'                => $isEmpty,
            'status'                  => $status,
            'lines'                   => $payload['lines'] ?? [],
            'engine'                  => $payload['engine'] ?? null,
            'text_present'            => $payload['text_present'] ?? null,
            'det_model'               => $payload['det_model'] ?? null,
            'rec_model'               => $payload['rec_model'] ?? null,
            'processed_at'            => $payload['processed_at'] ?? now()->toIso8601String(),
            'processing_time_seconds' => isset($payload['processing_time_seconds']) && is_numeric($payload['processing_time_seconds'])
                ? round((float) $payload['processing_time_seconds'], 3)
                : null,
            'ocr_confidence'          => isset($payload['ocr_confidence']) && is_numeric($payload['ocr_confidence'])
                ? round((float) $payload['ocr_confidence'], 4)
                : null,
            'timings'                 => (isset($payload['timings']) && is_array($payload['timings'])) ? $payload['timings'] : null,
            'side'                    => $payload['side'] ?? 'unknown',
            'ref_source'              => $payload['ref_source'] ?? null,
            'similarity'              => $payload['similarity'] ?? null,
            'icon_summary'            => $payload['icon_summary'] ?? null,
            'visual_checks'           => $payload['visual_checks'] ?? null,
            'perbandingan'            => $payload['perbandingan'] ?? null,
            'reference_excerpt'       => $payload['reference_excerpt'] ?? null,
            'event'                   => $payload['event'] ?? 'slot_completed',
            'progress'                => $payload['progress'] ?? null,
            'is_final'                => (bool) ($payload['is_final'] ?? false),
        ], 300);

        $batchCache = 'check:ocr:batch:' . $batch;
        $prev = Cache::get($batchCache, []);
        $prev[$slot] = $cleaned;
        Cache::put($batchCache, $prev, 300);

        return $capture;
    }

    /**
     * Persist ringkasan batch_completed ke checking_sessions & pindahkan file capture.
     */
    public static function persistBatchSummary(CheckingSession $session, array $summaryPayload): void
    {
        $sumBatch = $session->batch_code;
        $sumCompare = (isset($summaryPayload['compare_summary']) && is_array($summaryPayload['compare_summary']))
            ? $summaryPayload['compare_summary']
            : [];
        $combined = $sumCompare['combined_overall'] ?? '-';

        $cachePayload = array_merge($summaryPayload, [
            'received_at' => $summaryPayload['received_at'] ?? now()->toIso8601String(),
        ]);
        Cache::put('check:ocr:batch_summary:' . $sumBatch, $cachePayload, 600);

        $passCount = (int) ($sumCompare['combined_pass_count'] ?? 0);
        $failCount = (int) ($sumCompare['combined_fail_count'] ?? 0);
        $skipCount = (int) ($sumCompare['combined_skip_count'] ?? 0);
        $totalCount = $passCount + $failCount + $skipCount;

        // Fallback: jika backend belum menghitung summary compare (mis. saat hanya ref_map dikirim),
        // hitung langsung dari hasil compare_verdict per-capture pada session ini.
        if ($totalCount === 0) {
            $captures = $session->captures()->get(['compare_verdict']);
            foreach ($captures as $cap) {
                $verdict = strtoupper((string) ($cap->compare_verdict ?? ''));
                if ($verdict === 'PASS') {
                    $passCount++;
                } elseif ($verdict === 'FAIL') {
                    $failCount++;
                } elseif ($verdict === 'SKIP') {
                    $skipCount++;
                }
            }
            $totalCount = $passCount + $failCount + $skipCount;
        }

        $allPass = ($failCount === 0 && $passCount > 0)
            || strtoupper((string) $combined) === 'PASS_ALL'
            || strtoupper((string) $combined) === 'PASS';
        $ocrVerdict = $allPass ? 'pass' : 'failed';
        $sessionCompareStatus = $allPass ? 'match' : (($passCount === 0) ? 'mismatch' : 'partial');

        $completedCount = (int) ($summaryPayload['completed_count'] ?? 0);
        $failedCount = (int) ($summaryPayload['failed_count'] ?? 0);
        $sessStatus = ($failedCount > 0 && $completedCount === 0)
            ? 'failed'
            : (($failedCount > 0) ? 'partial_failed' : 'completed');

        try {
            $sessUpdate = [
                'status'          => $sessStatus,
                'compared_at'     => now(),
                'compare_status'  => $sessionCompareStatus,
                'compare_summary' => [
                    'match'    => $passCount,
                    'mismatch' => $failCount,
                    'total'    => $totalCount,
                    'source'   => 'ocr_similarity',
                ],
            ];
            if (isset($summaryPayload['processing_time_total_seconds']) && is_numeric($summaryPayload['processing_time_total_seconds'])) {
                $sessUpdate['processing_time_total_seconds'] = round((float) $summaryPayload['processing_time_total_seconds'], 3);
            }
            $session->update($sessUpdate);
        } catch (\Exception $e) {
            Log::warning('[CHECK CALLBACK SUMMARY] session touch failed', [
                'batch' => $sumBatch,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            CheckStoragePath::moveSessionCapturesToVerdict($session, $ocrVerdict);
        } catch (\Exception $moveEx) {
            Log::warning('[CHECK CALLBACK SUMMARY] move captures failed', [
                'batch' => $sumBatch,
                'error' => $moveEx->getMessage(),
            ]);
        }
    }

    /**
     * Fallback PULL dari FastAPI GET /api/check/ocr/{batch_code} saat ada slot/summary
     * yang tertinggal NULL karena webhook callback gagal atau terhambat.
     *
     * @return bool True jika ada data DB yang diperbarui.
     */
    public static function pullMissingResultsFromFastApi(CheckingSession $session): bool
    {
        if ($session->external_status !== 'sent' || empty($session->batch_code)) {
            return false;
        }

        $missingCaps = [];
        foreach ($session->captures as $c) {
            if (!empty($c->manual_corrected)) {
                continue;
            }
            $isMissingText = $c->cleaned_text === null || in_array($c->ocr_status, [null, '', 'pending'], true);
            $isMissingVerdict = $c->compare_verdict === null && $c->compare_match === null;
            if ($isMissingText || $isMissingVerdict) {
                $missingCaps[(int) $c->slot_number] = $c;
            }
        }

        $needsSummary = $session->compared_at === null || $session->compare_status === null;
        if (empty($missingCaps) && !$needsSummary) {
            return false;
        }

        $cdKey = 'check:ocr:pull_cd:' . $session->id;
        if (Cache::has($cdKey)) {
            return false;
        }
        Cache::put($cdKey, true, 4);

        $ocrProcessUrl = config('services.check_ocr.ocr_url', 'http://127.0.0.1:9000/api/check/ocr/process');
        $ocrBase = preg_replace('#/process/?$#', '', rtrim((string) $ocrProcessUrl, '/'));
        $url = $ocrBase . '/' . rawurlencode($session->batch_code);
        $apiKey = config('services.check_ocr.api_key')
            ?? config('services.check_external.api_key')
            ?? config('services.ocr.callback_api_key', '');

        try {
            $client = new Client([
                'timeout'         => 3.0,
                'connect_timeout' => 1.5,
                'http_errors'     => false,
            ]);
            $headers = ['Accept' => 'application/json'];
            if (!empty($apiKey)) {
                $headers['X-API-Key'] = $apiKey;
            }

            $resp = $client->get($url, ['headers' => $headers]);
            if ($resp->getStatusCode() !== 200) {
                return false;
            }

            $body = json_decode($resp->getBody()->getContents(), true);
            if (!is_array($body) || empty($body['success']) || empty($body['slots']) || !is_array($body['slots'])) {
                return false;
            }

            $updated = false;
            foreach ($body['slots'] as $slotItem) {
                if (!is_array($slotItem)) {
                    continue;
                }
                $slotNo = (int) ($slotItem['slot'] ?? 0);
                $st = (string) ($slotItem['status'] ?? '');
                if ($slotNo <= 0 || !in_array($st, ['success', 'failed'], true)) {
                    continue;
                }
                if (!isset($missingCaps[$slotNo])) {
                    continue;
                }
                $savedCap = self::persistSlotPayload($session, $slotItem, $missingCaps[$slotNo]);
                if ($savedCap) {
                    $updated = true;
                }
            }

            $overall = (string) ($body['overall_status'] ?? '');
            if ($needsSummary && in_array($overall, ['completed', 'partial_failed', 'failed'], true) && isset($body['compare_summary'])) {
                $sumPayload = [
                    'event'                         => 'batch_completed',
                    'batch_code'                    => $session->batch_code,
                    'overall_status'                => $overall,
                    'progress'                      => $body['progress'] ?? null,
                    'completed_count'               => $body['completed_count'] ?? 0,
                    'failed_count'                => $body['failed_count'] ?? 0,
                    'processing_time_total_seconds' => $body['processing_time_total_seconds'] ?? null,
                    'is_final'                      => true,
                    'compare_summary'               => $body['compare_summary'],
                    'completed_at'                  => $body['completed_at'] ?? now()->toIso8601String(),
                ];
                self::persistBatchSummary($session, $sumPayload);
                $updated = true;
            }

            if ($updated) {
                Log::info('[CHECK PULL FALLBACK] Synced missing OCR/compare from FastAPI', [
                    'session_id' => $session->id,
                    'batch_code' => $session->batch_code,
                ]);
            }

            return $updated;
        } catch (\Exception $e) {
            Log::debug('[CHECK PULL FALLBACK] skipped', [
                'session_id' => $session->id,
                'batch_code' => $session->batch_code,
                'error'      => $e->getMessage(),
            ]);
            return false;
        }
    }
}
