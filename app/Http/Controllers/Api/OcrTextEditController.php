<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\OcrTextEditLog;
use App\Models\Reference;
use App\Models\ReferenceOcrResult;
use App\Services\ActiveReferenceService;
use App\Services\CheckOcrClient;
use App\Services\TypoSuggestClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OcrTextEditController extends Controller
{
    /**
     * Normalisasi teks editan user: hapus karakter kontrol Bidi/zero-width,
     * samakan line ending, rapikan spasi horizontal, dan buang baris kosong.
     */
    private function normalizeEditedText(string $raw): array
    {
        $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $raw) ?? $raw;
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        $lines = [];
        foreach (explode("\n", $clean) as $line) {
            $trimmed = trim((string) preg_replace('/[ \t]+/u', ' ', $line));
            if ($trimmed !== '') {
                $lines[] = $trimmed;
            }
        }

        return [
            'cleaned_text' => implode("\n", $lines),
            'lines'        => $lines,
        ];
    }

    /**
     * Cek apakah Reference (atau baris lain dalam set-nya) baru saja dipakai sesi Check (<10 menit).
     */
    private function findRecentUsageForReferenceSet(Reference $ref): ?array
    {
        try {
            $setKey = $ref->effectiveSetKey();
            $ids = $setKey !== ''
                ? ActiveReferenceService::findRowsForKey($setKey, ['id'])->pluck('id')->all()
                : [(int) $ref->id];
            if (empty($ids)) {
                $ids = [(int) $ref->id];
            }

            $latest = DB::table('checking_sessions')
                ->whereIn('reference_id', $ids)
                ->orderByDesc('id')
                ->first(['batch_code', 'created_at']);

            if ($latest && !empty($latest->created_at)) {
                $ago = time() - \Carbon\Carbon::parse($latest->created_at)->timestamp;
                if ($ago >= 0 && $ago < 600) {
                    return [
                        'batch_code'  => $latest->batch_code ?? '-',
                        'seconds_ago' => $ago,
                    ];
                }
            }
        } catch (\Exception $e) {
            // Best-effort: jangan buntu bila DB query gagal
        }

        return null;
    }

    /**
     * Pastikan nilai label sisi valid ('front' | 'back' | 'single').
     */
    private function resolveReferenceSide(?string $requestedSide, Reference $ref): string
    {
        $s = strtolower(trim((string) ($requestedSide ?: $ref->side ?: 'front')));
        if (!in_array($s, ['front', 'back', 'single'], true)) {
            return 'front';
        }
        return $s;
    }

    private function resolveSlotKeyForReference(Reference $ref, string $side, ?int $slotNo = null): string
    {
        if ($slotNo !== null && in_array($side, ['front', 'back'], true)) {
            return $side . $slotNo;
        }
        $fn = strtolower((string) ($ref->filename ?? ''));
        if (preg_match('/(front|back)[_-]?([12])/i', $fn, $m)) {
            return strtolower($m[1]) . $m[2];
        }
        return ($side === 'back') ? 'back1' : 'front1';
    }

    private function syncCheckCaptureCache(CheckCapture $capture, ?string $cleanedText = null, ?array $similarityOverride = null): void
    {
        $batchCode = $capture->session ? $capture->session->batch_code : null;
        if (!$batchCode) {
            return;
        }

        $cacheKey = 'check:ocr:result:' . $batchCode . ':' . (int) $capture->slot_number;
        $cached = Cache::get($cacheKey);
        if (!is_array($cached)) {
            return;
        }

        $cached['cleaned_text'] = $cleanedText ?? $capture->cleaned_text;
        $cached['cleaned_text_original'] = $capture->cleaned_text_original;
        $cached['compare_score_original'] = $capture->compare_score_original;
        $cached['manual_corrected'] = (bool) $capture->manual_corrected;
        $cached['text_edited_by_name'] = $capture->text_edited_by_name;
        $cached['text_edited_at'] = $capture->text_edited_at ? $capture->text_edited_at->toIso8601String() : null;
        $cached['text_edit_note'] = $capture->text_edit_note;
        if (isset($cached['similarity']) && is_array($cached['similarity'])) {
            $cached['similarity']['score'] = $capture->compare_score;
            if (is_array($similarityOverride)) {
                if (array_key_exists('diff_details', $similarityOverride)) {
                    $cached['similarity']['diff_details'] = $similarityOverride['diff_details'];
                }
                if (array_key_exists('numeric_diff', $similarityOverride)) {
                    $cached['similarity']['numeric_diff'] = $similarityOverride['numeric_diff'];
                }
            }
        }
        Cache::put($cacheKey, $cached, 300);
    }

    /**
     * Edit teks OCR pada 1 slot Reference (berlaku langsung pada Reference yang sama).
     * PATCH /api/references/{reference}/ocr-text
     */
    public function updateReferenceOcrText(Request $request, $id)
    {
        $validated = $request->validate([
            'text'                 => 'required|string|max:5000',
            'side'                 => 'nullable|string|in:front,back,single',
            'slot'                 => 'nullable|integer|min:1|max:2',
            'note'                 => 'nullable|string|max:255',
            'suggestions_accepted' => 'nullable|array|max:50',
        ]);

        $norm = $this->normalizeEditedText((string) $validated['text']);
        if ($norm['cleaned_text'] === '') {
            return response()->json([
                'success' => false,
                'message' => 'Teks OCR tidak boleh kosong.',
                'error'   => 'empty_text',
            ], 422);
        }

        $ref = Reference::with('ocrResult')->find($id);
        if (!$ref) {
            return response()->json([
                'success' => false,
                'message' => 'Reference tidak ditemukan.',
            ], 404);
        }

        $ocr = $ref->ocrResult;
        if (!$ocr) {
            return response()->json([
                'success' => false,
                'message' => 'Reference ini belum memiliki hasil OCR.',
            ], 422);
        }

        $force = ((string) $request->query('force', $request->input('force', ''))) === '1';
        $recent = $this->findRecentUsageForReferenceSet($ref);
        if ($recent !== null && !$force) {
            return response()->json([
                'success' => false,
                'message' => 'Reference ini baru dipakai sesi Check (' . $recent['batch_code'] . '). Ulangi dengan force=1 bila yakin ingin mengubah teks acuan.',
                'error'   => 'recently_used',
                'data'    => $recent,
            ], 409);
        }

        $user = $request->user();
        $editorName = trim((string) ($user->name ?? '')) ?: ('NIK ' . ($user->nik ?? $user->id));
        $side = $this->resolveReferenceSide($validated['side'] ?? null, $ref);
        $slotKey = $this->resolveSlotKeyForReference($ref, $side, isset($validated['slot']) ? (int) $validated['slot'] : null);
        $note = isset($validated['note']) ? (trim((string) $validated['note']) ?: null) : null;
        $accepted = $validated['suggestions_accepted'] ?? null;

        $oldText = (string) ($ocr->getRawOriginal('cleaned_text') ?? $ocr->cleaned_text ?? '');
        if ($side === 'back' && $ocr->getRawOriginal('cleaned_text_back') !== null) {
            $oldText = (string) $ocr->getRawOriginal('cleaned_text_back');
        }

        DB::transaction(function () use ($ocr, $user, $editorName, $side, $slotKey, $norm, $oldText, $note, $accepted) {
            // Snapshot teks asli dari model hanya pada edit pertama.
            if ($ocr->cleaned_text_original === null) {
                $ocr->cleaned_text_original = $ocr->getRawOriginal('cleaned_text');
                $ocr->lines_original = $ocr->lines;
                $ocr->cleaned_text_front_original = $ocr->getRawOriginal('cleaned_text_front');
                $ocr->lines_front_original = $ocr->lines_front;
                $ocr->cleaned_text_back_original = $ocr->getRawOriginal('cleaned_text_back');
                $ocr->lines_back_original = $ocr->lines_back;
            }

            $ocr->cleaned_text = $norm['cleaned_text'];
            $ocr->lines = $norm['lines'];

            if ($side === 'back') {
                $ocr->cleaned_text_back = $norm['cleaned_text'];
                $ocr->lines_back = $norm['lines'];
                $ocr->has_back = true;
            } else {
                $ocr->cleaned_text_front = $norm['cleaned_text'];
                $ocr->lines_front = $norm['lines'];
            }

            if (is_array($ocr->external_response)) {
                $ext = $ocr->external_response;
                $ext['cleaned_text'] = $norm['cleaned_text'];
                $ext['lines'] = $norm['lines'];
                $ocr->external_response = $ext;
            }

            $ocr->edited_by = $user->id;
            $ocr->edited_by_name = $editorName;
            $ocr->edited_at = now();
            $ocr->edit_note = $note;
            $ocr->edit_count = ((int) ($ocr->edit_count ?? 0)) + 1;
            $ocr->save();

            OcrTextEditLog::create([
                'target_type'          => 'reference_ocr_result',
                'target_id'            => $ocr->id,
                'slot_key'             => $slotKey,
                'user_id'              => $user->id,
                'editor_name'          => $editorName,
                'action'               => 'edit',
                'old_text'             => $oldText,
                'new_text'             => $norm['cleaned_text'],
                'note'                 => $note,
                'suggestions_accepted' => $accepted,
            ]);
        });

        ActiveReferenceService::forgetAllUsersCache();
        Cache::forget('ocr:vocab:ref_tokens');

        Log::info('[OCR-EDIT] reference text updated', [
            'user_id'      => $user->id,
            'editor_name'  => $editorName,
            'reference_id' => $ref->id,
            'ocr_id'       => $ocr->id,
            'slot_key'     => $slotKey,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Teks OCR Reference berhasil diperbarui oleh ' . $editorName . '.',
            'data'    => $ocr->fresh(),
        ], 200);
    }

    /**
     * Kembalikan teks OCR Reference ke hasil asli model.
     * POST /api/references/{reference}/ocr-text/revert
     */
    public function revertReferenceOcrText(Request $request, $id)
    {
        $ref = Reference::with('ocrResult')->find($id);
        if (!$ref) {
            return response()->json(['success' => false, 'message' => 'Reference tidak ditemukan.'], 404);
        }

        $ocr = $ref->ocrResult;
        if (!$ocr || $ocr->cleaned_text_original === null) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada riwayat edit yang dapat dikembalikan pada Reference ini.',
                'error'   => 'no_original_snapshot',
            ], 422);
        }

        $force = ((string) $request->query('force', $request->input('force', ''))) === '1';
        $recent = $this->findRecentUsageForReferenceSet($ref);
        if ($recent !== null && !$force) {
            return response()->json([
                'success' => false,
                'message' => 'Reference ini baru dipakai sesi Check (' . $recent['batch_code'] . '). Ulangi dengan force=1 bila yakin ingin revert.',
                'error'   => 'recently_used',
                'data'    => $recent,
            ], 409);
        }

        $user = $request->user();
        $editorName = trim((string) ($user->name ?? '')) ?: ('NIK ' . ($user->nik ?? $user->id));
        $side = $this->resolveReferenceSide(null, $ref);
        $slotKey = $this->resolveSlotKeyForReference($ref, $side);
        $oldText = (string) ($ocr->getRawOriginal('cleaned_text') ?? $ocr->cleaned_text ?? '');
        $restoredText = (string) $ocr->cleaned_text_original;

        DB::transaction(function () use ($ocr, $user, $editorName, $slotKey, $oldText, $restoredText) {
            $ocr->cleaned_text = $ocr->cleaned_text_original;
            $ocr->lines = $ocr->lines_original;
            $ocr->cleaned_text_front = $ocr->cleaned_text_front_original;
            $ocr->lines_front = $ocr->lines_front_original;
            $ocr->cleaned_text_back = $ocr->cleaned_text_back_original;
            $ocr->lines_back = $ocr->lines_back_original;

            if (is_array($ocr->external_response)) {
                $ext = $ocr->external_response;
                $ext['cleaned_text'] = $ocr->cleaned_text_original;
                $ext['lines'] = $ocr->lines_original;
                $ocr->external_response = $ext;
            }

            $ocr->edited_by = $user->id;
            $ocr->edited_by_name = $editorName;
            $ocr->edited_at = now();
            $ocr->edit_note = 'Dikembalikan ke hasil asli model';
            $ocr->edit_count = ((int) ($ocr->edit_count ?? 0)) + 1;
            $ocr->save();

            OcrTextEditLog::create([
                'target_type' => 'reference_ocr_result',
                'target_id'   => $ocr->id,
                'slot_key'    => $slotKey,
                'user_id'     => $user->id,
                'editor_name' => $editorName,
                'action'      => 'revert',
                'old_text'    => $oldText,
                'new_text'    => $restoredText,
                'note'        => 'Dikembalikan ke hasil asli model',
            ]);
        });

        ActiveReferenceService::forgetAllUsersCache();
        Cache::forget('ocr:vocab:ref_tokens');

        return response()->json([
            'success' => true,
            'message' => 'Teks Reference dikembalikan ke hasil asli model oleh ' . $editorName . '.',
            'data'    => $ocr->fresh(),
        ], 200);
    }

    /**
     * Pratinjau hitung ulang similarity teks Check tanpa menyimpan (KHUSUS slot PASS).
     * POST /api/check/captures/{capture}/recompare-preview
     */
    public function recomparePreview(Request $request, $captureId, CheckOcrClient $checkOcrClient)
    {
        $validated = $request->validate([
            'text' => 'required|string|max:5000',
        ]);

        $capture = CheckCapture::with('session')->find($captureId);
        if (!$capture) {
            return response()->json([
                'success' => false,
                'message' => 'Capture slot tidak ditemukan.',
            ], 404);
        }

        $user = $request->user();
        $ownerId = $capture->session ? (int) $capture->session->user_id : (int) $capture->user_id;
        if (($user->role ?? 'operator') !== 'admin' && $ownerId !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak berwenang mengakses sesi pemeriksaan milik operator lain.',
            ], 403);
        }

        $verdict = strtoupper(trim((string) ($capture->compare_verdict ?? '')));
        if ($verdict === '' && $capture->compare_match !== null) {
            $verdict = $capture->compare_match ? 'PASS' : 'FAIL';
        }
        if ($verdict !== 'PASS') {
            return response()->json([
                'success' => false,
                'message' => 'Hitung ulang koreksi hanya diizinkan pada slot yang sudah berstatus PASS.',
                'error'   => 'edit_only_allowed_on_pass',
            ], 422);
        }

        $norm = $this->normalizeEditedText((string) $validated['text']);
        if ($norm['cleaned_text'] === '') {
            return response()->json([
                'success' => false,
                'message' => 'Teks hasil koreksi tidak boleh kosong.',
                'error'   => 'empty_text',
            ], 422);
        }

        $refText = CheckOcrClient::resolveReferenceTextForSlot($capture->session, (int) $capture->slot_number);
        if ($refText === null || $refText === '') {
            return response()->json([
                'success'      => true,
                'unavailable'  => false,
                'no_reference' => true,
                'data'         => [
                    'verdict'    => 'SKIP',
                    'score'      => $capture->compare_score,
                    'would_fail' => false,
                    'similarity' => null,
                ],
            ], 200);
        }

        $recompare = $checkOcrClient->recompareText($refText, $norm['cleaned_text'], $norm['lines']);
        if (empty($recompare['success']) || !is_array($recompare['similarity'] ?? null)) {
            return response()->json([
                'success'     => true,
                'unavailable' => true,
                'data'        => [
                    'verdict'    => $verdict,
                    'score'      => $capture->compare_score,
                    'would_fail' => false,
                    'similarity' => null,
                ],
            ], 200);
        }

        $sim = $recompare['similarity'];
        $wouldFail = strtoupper(trim((string) ($sim['verdict'] ?? ''))) === 'FAIL';

        return response()->json([
            'success'     => true,
            'unavailable' => false,
            'data'        => [
                'verdict'    => $sim['verdict'] ?? $verdict,
                'score'      => $sim['score'] ?? $capture->compare_score,
                'would_fail' => $wouldFail,
                'similarity' => $sim,
            ],
        ], 200);
    }

    /**
     * Koreksi teks hasil Check Label pada 1 slot capture (KHUSUS slot yang sudah berstatus PASS).
     * PATCH /api/check/captures/{capture}/text
     */
    public function updateCheckCaptureText(Request $request, $captureId, CheckOcrClient $checkOcrClient)
    {
        $validated = $request->validate([
            'text'                 => 'required|string|max:5000',
            'note'                 => 'nullable|string|max:255',
            'suggestions_accepted' => 'nullable|array|max:50',
        ]);

        $capture = CheckCapture::with('session')->find($captureId);
        if (!$capture) {
            return response()->json([
                'success' => false,
                'message' => 'Capture slot tidak ditemukan.',
            ], 404);
        }

        $user = $request->user();
        $ownerId = $capture->session ? (int) $capture->session->user_id : (int) $capture->user_id;
        if (($user->role ?? 'operator') !== 'admin' && $ownerId !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak berwenang mengoreksi sesi pemeriksaan milik operator lain.',
            ], 403);
        }

        $verdict = strtoupper(trim((string) ($capture->compare_verdict ?? '')));
        if ($verdict === '' && $capture->compare_match !== null) {
            $verdict = $capture->compare_match ? 'PASS' : 'FAIL';
        }
        if ($verdict !== 'PASS') {
            return response()->json([
                'success' => false,
                'message' => 'Koreksi teks hanya diizinkan pada slot yang sudah berstatus PASS.',
                'error'   => 'edit_only_allowed_on_pass',
            ], 422);
        }

        $norm = $this->normalizeEditedText((string) $validated['text']);
        if ($norm['cleaned_text'] === '') {
            return response()->json([
                'success' => false,
                'message' => 'Teks hasil koreksi tidak boleh kosong.',
                'error'   => 'empty_text',
            ], 422);
        }

        $editorName = trim((string) ($user->name ?? '')) ?: ('NIK ' . ($user->nik ?? $user->id));
        $note = isset($validated['note']) ? (trim((string) $validated['note']) ?: null) : null;
        $accepted = $validated['suggestions_accepted'] ?? null;
        $oldText = (string) ($capture->cleaned_text ?? '');
        $scoreBefore = $capture->compare_score;
        $scoreAfter = $capture->compare_score;
        $recompareSim = null;

        // Evaluasi ulang skor via FastAPI recompare-text (jika Reference & FastAPI tersedia).
        // Rule: edit TIDAK boleh menjatuhkan slot PASS menjadi FAIL!
        $refText = CheckOcrClient::resolveReferenceTextForSlot($capture->session, (int) $capture->slot_number);
        if ($refText !== null && $refText !== '') {
            $recompare = $checkOcrClient->recompareText($refText, $norm['cleaned_text'], $norm['lines']);
            if (!empty($recompare['success']) && is_array($recompare['similarity'] ?? null)) {
                $recompareSim = $recompare['similarity'];
                $newVerdict = strtoupper(trim((string) ($recompareSim['verdict'] ?? '')));
                if ($newVerdict === 'FAIL') {
                    $pct = isset($recompareSim['score']) ? round(((float) $recompareSim['score']) * 100, 1) : 0;
                    return response()->json([
                        'success'    => false,
                        'message'    => "Editan menurunkan skor kemiripan menjadi {$pct}% (FAIL). Koreksi pada slot PASS tidak diizinkan menurunkan kelulusan.",
                        'error'      => 'recompare_would_fail',
                        'similarity' => $recompareSim,
                    ], 422);
                }
                if (isset($recompareSim['score']) && is_numeric($recompareSim['score'])) {
                    $scoreAfter = (float) $recompareSim['score'];
                }
            }
        }

        DB::transaction(function () use ($capture, $user, $editorName, $norm, $oldText, $note, $accepted, $scoreBefore, $scoreAfter) {
            if ($capture->cleaned_text_original === null) {
                $capture->cleaned_text_original = $capture->cleaned_text;
                $capture->compare_score_original = $capture->compare_score;
            }

            $capture->cleaned_text = $norm['cleaned_text'];
            $capture->compare_score = $scoreAfter;
            $capture->manual_corrected = true;
            $capture->text_edited_by = $user->id;
            $capture->text_edited_by_name = $editorName;
            $capture->text_edited_at = now();
            $capture->text_edit_note = $note;
            $capture->save();

            OcrTextEditLog::create([
                'target_type'          => 'check_capture',
                'target_id'            => $capture->id,
                'slot_key'             => 'slot' . (int) $capture->slot_number,
                'user_id'              => $user->id,
                'editor_name'          => $editorName,
                'action'               => 'edit',
                'old_text'             => $oldText,
                'new_text'             => $norm['cleaned_text'],
                'note'                 => $note,
                'suggestions_accepted' => $accepted,
                'verdict_before'       => 'PASS',
                'verdict_after'        => 'PASS',
                'score_before'         => $scoreBefore,
                'score_after'          => $scoreAfter,
            ]);
        });

        $fresh = $capture->fresh('session');
        $this->syncCheckCaptureCache($fresh, null, $recompareSim);

        Log::info('[OCR-EDIT] check capture text corrected', [
            'user_id'      => $user->id,
            'editor_name'  => $editorName,
            'capture_id'   => $capture->id,
            'slot_number'  => $capture->slot_number,
            'score_before' => $scoreBefore,
            'score_after'  => $scoreAfter,
        ]);

        return response()->json([
            'success'    => true,
            'message'    => 'Koreksi teks Check berhasil disimpan oleh ' . $editorName . '.',
            'data'       => $fresh,
            'similarity' => $recompareSim,
        ], 200);
    }

    /**
     * Kembalikan teks Check slot ke hasil asli model.
     * POST /api/check/captures/{capture}/text/revert
     */
    public function revertCheckCaptureText(Request $request, $captureId)
    {
        $capture = CheckCapture::with('session')->find($captureId);
        if (!$capture) {
            return response()->json(['success' => false, 'message' => 'Capture slot tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $ownerId = $capture->session ? (int) $capture->session->user_id : (int) $capture->user_id;
        if (($user->role ?? 'operator') !== 'admin' && $ownerId !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        if ($capture->cleaned_text_original === null) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada koreksi teks yang dapat dikembalikan pada slot ini.',
                'error'   => 'no_original_snapshot',
            ], 422);
        }

        $editorName = trim((string) ($user->name ?? '')) ?: ('NIK ' . ($user->nik ?? $user->id));
        $oldText = (string) ($capture->cleaned_text ?? '');
        $scoreBefore = $capture->compare_score;
        $restoredScore = $capture->compare_score_original ?? $capture->compare_score;
        $verdict = $capture->compare_verdict ?: ($capture->compare_match ? 'PASS' : 'FAIL');

        DB::transaction(function () use ($capture, $user, $editorName, $oldText, $scoreBefore, $restoredScore, $verdict) {
            $capture->cleaned_text = $capture->cleaned_text_original;
            $capture->compare_score = $restoredScore;
            $capture->manual_corrected = false;
            $capture->text_edited_by = $user->id;
            $capture->text_edited_by_name = $editorName;
            $capture->text_edited_at = now();
            $capture->text_edit_note = 'Dikembalikan ke hasil asli model';
            $capture->save();

            OcrTextEditLog::create([
                'target_type'    => 'check_capture',
                'target_id'      => $capture->id,
                'slot_key'       => 'slot' . (int) $capture->slot_number,
                'user_id'        => $user->id,
                'editor_name'    => $editorName,
                'action'         => 'revert',
                'old_text'       => $oldText,
                'new_text'       => $capture->cleaned_text_original,
                'note'           => 'Dikembalikan ke hasil asli model',
                'verdict_before' => $verdict,
                'verdict_after'  => $verdict,
                'score_before'   => $scoreBefore,
                'score_after'    => $restoredScore,
            ]);
        });

        $fresh = $capture->fresh('session');
        $this->syncCheckCaptureCache($fresh);

        return response()->json([
            'success' => true,
            'message' => 'Teks slot Check dikembalikan ke hasil asli model oleh ' . $editorName . '.',
            'data'    => $fresh,
        ], 200);
    }

    /**
     * Ambil riwayat perubahan teks OCR (dilengkapi nama dan NIK pengedit).
     * GET /api/ocr-text-edits?target_type=...&target_id=...
     */
    public function indexEditLogs(Request $request)
    {
        $validated = $request->validate([
            'target_type' => 'required|string|in:reference_ocr_result,check_capture',
            'target_id'   => 'required|integer|min:1',
        ]);

        $targetType = $validated['target_type'];
        $targetId = (int) $validated['target_id'];
        $user = $request->user();

        if ($targetType === 'check_capture') {
            $capture = CheckCapture::with('session')->find($targetId);
            if (!$capture) {
                return response()->json(['success' => false, 'message' => 'Capture tidak ditemukan.'], 404);
            }
            $ownerId = $capture->session ? (int) $capture->session->user_id : (int) $capture->user_id;
            if (($user->role ?? 'operator') !== 'admin' && $ownerId !== (int) $user->id) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }
        }

        $logs = OcrTextEditLog::with('user:id,name,nik')
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (OcrTextEditLog $log) {
                $arr = $log->toArray();
                $arr['editor_nik'] = $log->user ? $log->user->nik : null;
                return $arr;
            })
            ->all();

        return response()->json([
            'success' => true,
            'data'    => $logs,
        ], 200);
    }

    /**
     * Kumpulkan kosakata domain dari ReferenceOcrResult yang ada (khusus mode reference).
     */
    private function collectReferenceVocabTokens(): array
    {
        return Cache::remember('ocr:vocab:ref_tokens', 300, function () {
            $texts = ReferenceOcrResult::query()
                ->where('status', 'success')
                ->whereNotNull('cleaned_text')
                ->orderByDesc('id')
                ->limit(150)
                ->pluck('cleaned_text');

            $tokens = [];
            foreach ($texts as $txt) {
                if (!is_string($txt) || strtolower(trim($txt)) === 'none') {
                    continue;
                }
                if (class_exists(\Normalizer::class)) {
                    $normalizedTxt = \Normalizer::normalize($txt, \Normalizer::FORM_C);
                    if (is_string($normalizedTxt)) {
                        $txt = $normalizedTxt;
                    }
                }
                foreach (preg_split('/\s+/u', $txt) as $raw) {
                    $core = trim((string) preg_replace('/^[\(\[\{"\',.;:!?\x{060C}\x{061B}\x{061F}\/\\\\]+|[\)\]\}\"\',.;:!?\x{060C}\x{061B}\x{061F}\/\\\\]+$/u', '', $raw));
                    $len = mb_strlen($core, 'UTF-8');
                    if ($len < 3 || $len > 40) {
                        continue;
                    }
                    // Kumpulkan token satu-aksara (termasuk majemuk slash tanpa digit seperti CHICA/EXP/EXTRA).
                    if (preg_match('/^(\p{Latin}+(?:\/\p{Latin}+)*|\p{Cyrillic}+(?:\/\p{Cyrillic}+)*|\p{Greek}+(?:\/\p{Greek}+)*|\p{Arabic}+(?:\/\p{Arabic}+)*)$/u', $core)) {
                        $normalized = preg_match('/^\p{Arabic}+(?:\/\p{Arabic}+)*$/u', $core)
                            ? $core
                            : mb_strtoupper($core, 'UTF-8');
                        $tokens[$normalized] = true;
                        if (count($tokens) >= 600) {
                            break 2;
                        }
                    }
                }
            }

            return array_keys($tokens);
        });
    }

    /**
     * Proxy ke FastAPI POST /api/ocr/suggest-corrections (advisory-only).
     * POST /api/ocr/suggest-corrections
     */
    public function suggestCorrections(Request $request, TypoSuggestClient $client)
    {
        $validated = $request->validate([
            'text'        => 'nullable|string|max:5000',
            'mode'        => 'required|string|in:reference,check',
            'line_scores' => 'nullable|array|max:200',
            'scripts'     => 'nullable|array|max:10',
        ]);

        $text = (string) ($validated['text'] ?? '');
        if (trim($text) === '') {
            return response()->json([
                'success'     => true,
                'unavailable' => false,
                'data'        => [
                    'suggestions' => [],
                    'flags'       => [],
                    'mode'        => $validated['mode'],
                ],
            ], 200);
        }

        // Prinsip keamanan 6: mode "check" TIDAK pernah memakai vocab Reference.
        $extraVocab = ($validated['mode'] === 'reference')
            ? $this->collectReferenceVocabTokens()
            : [];

        $res = $client->suggest(
            $text,
            $validated['mode'],
            $validated['line_scores'] ?? null,
            $validated['scripts'] ?? null,
            $extraVocab
        );

        return response()->json([
            'success'     => true,
            'unavailable' => (bool) ($res['unavailable'] ?? false),
            'data'        => $res['data'],
        ], 200);
    }
}
