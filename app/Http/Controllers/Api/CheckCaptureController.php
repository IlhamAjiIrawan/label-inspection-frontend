<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheckCapture;
use App\Models\CheckingSession;
use App\Models\ManualReference;
use App\Models\Reference;
use App\Services\ActiveReferenceService;
use App\Services\CheckOcrSyncService;
use App\Services\CheckStoragePath;
use App\Services\ReferenceMatcherClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CheckCaptureController extends Controller
{
    /**
     * Store batch 4 label captures at once (radius luas +10mm tol, was 5).
     *
     * POST /api/check/captures
     * Content-Type: multipart/form-data
     * Fields: images[0..n] (1-5 files, was 4-5), reference_id, batch_code (nullable), filenames[0..n] (nullable), slot_numbers[0..n] (nullable)
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeBatch(Request $request)
    {
        $validated = $request->validate([
            'images'            => 'required|array|between:1,5',
            'images.*'          => 'required|image|mimes:png,jpg,jpeg|max:5120',
            'reference_id'      => 'nullable|integer|exists:references,id|required_without:manual_reference_id',
            'manual_reference_id' => 'nullable|integer|exists:manual_references,id|required_without:reference_id',
            'input_source'      => 'nullable|string|in:camera,upload',
            'batch_code'        => 'nullable|string|max:40|regex:/^[A-Za-z0-9\-_]+$/',
            'set_code'          => 'nullable|string|max:64|regex:/^[A-Za-z0-9\-_]+$/',
            'sheet_no'          => 'nullable|integer|min:1|max:' . CheckingSession::MAX_SHEETS,
            'sheet_count'       => 'nullable|integer|min:1|max:' . CheckingSession::MAX_SHEETS,
            'filenames'         => 'nullable|array|between:1,5',
            'filenames.*'       => 'nullable|string|max:255',
            'slot_numbers'      => 'nullable|array|between:1,5',
            'slot_numbers.*'    => 'nullable|integer|min:1|max:5',
            'match_mode'                 => 'nullable|string|in:single,auto_confident,auto_override,ambiguous_picked,manual_pool,manual_reference',
            'auto_match_score'           => 'nullable|numeric|min:0|max:1',
            'split_preview_time_seconds' => 'nullable|numeric|min:0|max:3600',
            'client_elapsed_seconds'     => 'nullable|numeric|min:0|max:3600',
        ]);

        if (!empty($validated['reference_id']) && !empty($validated['manual_reference_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih salah satu acuan: reference_id atau manual_reference_id.',
                'errors'  => ['manual_reference_id' => ['Tidak boleh mengirim reference_id dan manual_reference_id bersamaan.']],
            ], 422);
        }

        $isManualTest = !empty($validated['manual_reference_id']);
        $inputSource = $validated['input_source'] ?? 'camera';
        $reference = null;
        $manualReference = null;

        if ($isManualTest) {
            $manualReference = ManualReference::with('sheets')->find($validated['manual_reference_id']);
            if (!$manualReference) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reference Manual tidak ditemukan',
                ], 404);
            }
            $sheetNo = (int) ($validated['sheet_no'] ?? 1);
            $sheetCount = (int) ($validated['sheet_count'] ?? ($manualReference->sheet_count ?? 1));
            $templateId = 'MAN';
            $templateName = mb_substr((string) $manualReference->name, 0, 50);
            $templateWidth = 160;
            $templateHeight = 35;
            $refIdForPath = (int) $manualReference->id;
        } else {
            // Guard acuan aktif per-user: checking wajib punya acuan aktif (auto-default ke katalog global bila baru login)
            if (!ActiveReferenceService::hasActiveReference((int) $request->user()->id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Belum ada Reference acuan aktif. Buat atau aktifkan dulu lewat menu Reference → Choose Label Reference → Gunakan.',
                ], 422);
            }

            // Katalog Master Reference bersifat global lintas user; CheckingSession tetap terisolasi per user_id
            $reference = Reference::find($validated['reference_id']);

            if (!$reference) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reference tidak ditemukan',
                ], 404);
            }

            $sheetNo = (int) ($validated['sheet_no'] ?? ($reference->sheet_no ?? 1));
            $sheetCount = (int) ($validated['sheet_count'] ?? ($reference->sheet_count ?? 1));
            $templateId = (string) $reference->template_id;
            $templateName = (string) $reference->template_name;
            $templateWidth = (int) $reference->template_width;
            $templateHeight = (int) $reference->template_height;
            $refIdForPath = (int) $reference->id;
        }
        if ($sheetNo > $sheetCount) {
            return response()->json([
                'success' => false,
                'message' => 'sheet_no tidak boleh lebih besar dari sheet_count',
                'errors'  => ['sheet_no' => ['sheet_no must be <= sheet_count.']],
            ], 422);
        }
        $setCode = isset($validated['set_code']) ? substr(trim((string) $validated['set_code']), 0, 64) : null;
        if ($setCode === '') {
            $setCode = null;
        }
        if ($setCode === null && $sheetCount > 1) {
            $setCode = 'CHKSET-' . now()->format('Ymd-His') . '-' . Str::random(4);
        }

        // Idempotency: batch_code unique scoped user — if exists return existing (duplicate)
        $batchCode = $validated['batch_code'] ?? null;
        if (!empty($batchCode)) {
            $existing = CheckingSession::where('batch_code', $batchCode)
                ->where('user_id', $request->user()->id)
                ->with(['captures' => function ($q) {
                    $q->orderBy('slot_number');
                }, 'reference'])
                ->first();

            if ($existing) {
                Log::info('[CHECK] batch duplicate — returning existing', [
                    'batch_code' => $batchCode,
                    'session_id' => $existing->id,
                    'user_id'    => $request->user()->id,
                ]);

                return response()->json([
                    'success'   => true,
                    'duplicate' => true,
                    'message'   => 'Batch already exists',
                    'data'      => [
                        'session'  => $existing->toArray(),
                        'captures' => $existing->captures->toArray(),
                    ],
                ], 200);
            }
        } else {
            // Generate unique batch_code server-side: CHK-YYYYMMDD-His-xxxx
            $attempts = 0;
            do {
                $batchCode = 'CHK-' . now()->format('Ymd-His') . '-' . Str::random(4);
                $exists = CheckingSession::where('batch_code', $batchCode)->exists();
                $attempts++;
            } while ($exists && $attempts < 3);
        }

        // Normalize filenames & slot_numbers — ensure N entries ordered (1-5)
        $filenames = $validated['filenames'] ?? [];
        $slotNumbers = $validated['slot_numbers'] ?? [];

        // Fill defaults if arrays not fully provided
        // Use re-indexed arrays to guarantee 0..(n-1) keys
        $images = $request->file('images');
        $images = array_values($images);
        $imageCount = count($images); // 1 (new) sampai 5 (compat lama)

        // Build slot mapping: if slot_numbers provided, use it; else 1..n
        $slots = [];
        for ($i = 0; $i < $imageCount; $i++) {
            $slot = isset($slotNumbers[$i]) && $slotNumbers[$i] !== null ? (int) $slotNumbers[$i] : ($i + 1);
            $slots[$i] = $slot;
        }
        if (count(array_unique($slots)) !== $imageCount) {
            return response()->json([
                'success' => false,
                'message' => 'Slot numbers must be unique 1..' . $imageCount,
                'errors'  => ['slot_numbers' => ['Slot numbers must be unique.']],
            ], 422);
        }
        // Sort by slot to keep deterministic order, but keep file association correct
        $indices = range(0, $imageCount - 1);
        usort($indices, function ($a, $b) use ($slots) {
            return $slots[$a] <=> $slots[$b];
        });

        $session = null;
        $captures = [];
        $writtenPaths = [];

        $matchMode = $validated['match_mode'] ?? ($isManualTest ? 'manual_reference' : null);
        $autoMatchScore = array_key_exists('auto_match_score', $validated) && $validated['auto_match_score'] !== null
            ? round((float) $validated['auto_match_score'], 4)
            : null;
        $splitPreviewTime = array_key_exists('split_preview_time_seconds', $validated) && $validated['split_preview_time_seconds'] !== null
            ? round((float) $validated['split_preview_time_seconds'], 3)
            : null;
        $clientElapsed = array_key_exists('client_elapsed_seconds', $validated) && $validated['client_elapsed_seconds'] !== null
            ? round((float) $validated['client_elapsed_seconds'], 3)
            : null;

        try {
            DB::transaction(function () use ($request, $reference, $manualReference, $isManualTest, $inputSource, $templateId, $templateName, $templateWidth, $templateHeight, $refIdForPath, $batchCode, $setCode, $sheetNo, $sheetCount, $matchMode, $autoMatchScore, $splitPreviewTime, $clientElapsed, $images, $filenames, $slots, $indices, &$session, &$captures, &$writtenPaths, $imageCount) {
                $session = CheckingSession::create([
                    'user_id'                    => $request->user()->id,
                    'reference_id'               => $reference ? $reference->id : null,
                    'manual_reference_id'        => $manualReference ? $manualReference->id : null,
                    'is_manual_test'             => $isManualTest,
                    'input_source'               => $inputSource,
                    'batch_code'                 => $batchCode,
                    'set_code'                   => $setCode,
                    'sheet_no'                   => $sheetNo,
                    'sheet_count'                => $sheetCount,
                    'template_id'                => $templateId,
                    'template_name'              => $templateName,
                    'template_width'             => $templateWidth,
                    'template_height'            => $templateHeight,
                    'total_slots'                => $imageCount, // 1 new, compat sampai 5 old
                    'status'                     => 'pending',
                    'match_mode'                 => $matchMode,
                    'auto_match_score'           => $autoMatchScore,
                    'split_preview_time_seconds' => $splitPreviewTime,
                    'client_elapsed_seconds'     => $clientElapsed,
                ]);

                // Sequential file write — loop sorted indices
                foreach ($indices as $idx) {
                    $file = $images[$idx];
                    $slotNumber = $slots[$idx];

                    // Resolve filename_original via basename sanitization (S-06)
                    $rawOriginal = $filenames[$idx] ?? null;
                    if (!empty($rawOriginal)) {
                        $filenameOriginal = basename($rawOriginal);
                    } else {
                        // Fallback server name
                        $ext = $file->getClientOriginalExtension() ?: 'png';
                        $filenameOriginal = 'check-' . strtolower($templateId) . '-' . now()->format('Ymd-His') . '-slot' . $slotNumber . '.' . $ext;
                    }
                    // Sanitize extension & ensure safe
                    $ext = CheckStoragePath::sanitizeExtension($file->getClientOriginalExtension());

                    // Server stored path & name: check-captures/check-pending/{YYYYMMDD}/{user-id}/{filename}
                    $date = now()->format('Ymd');
                    $path = CheckStoragePath::checkPendingRelativePath($request->user()->id, $refIdForPath, $session->id, $slotNumber, $ext, $date);
                    $storedName = basename($path);

                    // Read file contents safely
                    $contents = file_get_contents($file->getRealPath());
                    if ($contents === false) {
                        throw new \RuntimeException('Failed to read uploaded file for slot ' . $slotNumber);
                    }

                    // Validate mime real (S-03)
                    $mime = $file->getMimeType() ?: 'image/png';
                    if (!in_array($mime, ['image/png', 'image/jpeg', 'image/jpg'], true)) {
                        // Double check via finfo if needed
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $detected = finfo_file($finfo, $file->getRealPath());
                        finfo_close($finfo);
                        if (!in_array($detected, ['image/png', 'image/jpeg'], true)) {
                            throw new \RuntimeException('Invalid image mime for slot ' . $slotNumber . ': ' . $mime);
                        }
                        $mime = $detected;
                    }

                    // Get image dimensions — try getimagesize, fallback to 0
                    $resolutionW = 0;
                    $resolutionH = 0;
                    try {
                        $size = @getimagesize($file->getRealPath());
                        if ($size) {
                            $resolutionW = (int) $size[0];
                            $resolutionH = (int) $size[1];
                        }
                    } catch (\Exception $e) {
                        // ignore, keep 0 and let DB still store (but filesize must be valid)
                    }

                    $filesize = (int) $file->getSize();
                    if ($filesize <= 0) {
                        $filesize = strlen($contents);
                    }

                    // Store file — disk local (S-07 private)
                    $stored = Storage::disk('local')->put($path, $contents);
                    if (!$stored) {
                        throw new \RuntimeException('Failed to store image for slot ' . $slotNumber);
                    }
                    $writtenPaths[] = $path;

                    // Verify stored
                    if (!Storage::disk('local')->exists($path)) {
                        throw new \RuntimeException('Stored file not found for slot ' . $slotNumber);
                    }

                    $capture = CheckCapture::create([
                        'checking_session_id' => $session->id,
                        'user_id'             => $request->user()->id,
                        'reference_id'        => $reference ? $reference->id : null,
                        'manual_reference_id' => $manualReference ? $manualReference->id : null,
                        'is_manual_test'      => $isManualTest,
                        'input_source'        => $inputSource,
                        'slot_number'         => $slotNumber,
                        'image_path'          => $path,
                        'filename_original'   => $filenameOriginal,
                        'filename_stored'     => $storedName,
                        'resolution_w'        => $resolutionW,
                        'resolution_h'        => $resolutionH,
                        'filesize'            => $filesize,
                        'mime_type'           => $mime,
                        'status'              => 'pending',
                    ]);

                    $captures[] = $capture;
                }
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('[CHECK] batch store failed', [
                'user_id'             => $request->user()->id,
                'reference_id'        => $validated['reference_id'] ?? null,
                'manual_reference_id' => $validated['manual_reference_id'] ?? null,
                'batch_code'          => $batchCode,
                'error'               => $e->getMessage(),
            ]);

            // Cleanup any stored files if transaction partially wrote before exception
            foreach ($writtenPaths as $wp) {
                try {
                    Storage::disk('local')->delete($wp);
                } catch (\Exception $cleanupEx) {
                    Log::warning('[CHECK] cleanup failed', ['error' => $cleanupEx->getMessage(), 'path' => $wp]);
                }
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan batch. Coba lagi.',
                'error'   => $e->getMessage(),
            ], 500);
        }

        // Sort captures by slot_number for consistent response
        usort($captures, function ($a, $b) {
            return $a->slot_number <=> $b->slot_number;
        });

        Log::info('[CHECK] batch stored', [
            'session_id'          => $session->id,
            'batch_code'          => $batchCode,
            'user_id'             => $request->user()->id,
            'reference_id'        => $reference ? $reference->id : null,
            'manual_reference_id' => $manualReference ? $manualReference->id : null,
            'is_manual_test'      => $isManualTest,
            'input_source'        => $inputSource,
            'total'               => count($captures),
        ]);

        // --- Forward ke FastAPI external (async Job) — CP-030 ---
        $external = ['status' => 'pending', 'message' => 'Forwarding pending'];
        try {
            // Set queued dulu (kolom baru CP-030)
            try {
                $session->update(['external_status' => 'queued']);
                foreach ($captures as $c) {
                    $c->update(['external_status' => 'queued']);
                }
            } catch (\Exception $e) {
                // Kolom belum ada jika migration belum jalan — ignore, akan diisi Job
                Log::warning('[CHECK] external_status queued update failed (migration?)', ['error' => $e->getMessage()]);
            }

            \App\Jobs\ProcessCheckExternalForwardJob::dispatch($session->id);

            // Jika QUEUE_CONNECTION=sync, job sudah run inline — reload untuk dapat sent/failed
            if (config('queue.default') === 'sync') {
                $session->refresh();
                $session->load(['captures' => function ($q) { $q->orderBy('slot_number'); }]);
                $captures = $session->captures->all();
                $external = [
                    'status'      => $session->external_status ?? 'queued',
                    'saved_count' => $session->external_status === 'sent' ? count($captures) : 0,
                    'paths'       => collect($captures)->pluck('external_path')->filter()->values()->all(),
                    'response'    => $session->external_response,
                    'error'       => $session->external_error,
                    'batch_code'  => $session->batch_code,
                ];
            } else {
                $external = ['status' => 'queued', 'message' => 'Forwarding to external queued', 'batch_code' => $session->batch_code];
            }
        } catch (\Exception $e) {
            Log::warning('[CHECK] dispatch external failed', ['error' => $e->getMessage(), 'session_id' => $session->id]);
            $external = ['status' => 'failed', 'error' => $e->getMessage(), 'batch_code' => $session->batch_code];
            try {
                $session->update(['external_status' => 'failed', 'external_error' => $e->getMessage()]);
                foreach ($captures as $c) {
                    $c->update(['external_status' => 'failed', 'external_error' => $e->getMessage()]);
                }
            } catch (\Exception $ignore) {}
        }

        // Refresh final state for response (if sync already sent)
        try { $session->refresh(); } catch (\Exception $e) {}
        // Rebuild captures array with fresh external fields
        $freshCaptures = CheckCapture::where('checking_session_id', $session->id)->orderBy('slot_number')->get();

        $labelCount = count($freshCaptures);
        return response()->json([
            'success' => true,
            'message' => $labelCount . ' label berhasil disimpan',
            'data'    => [
                'session'  => $session->toArray(),
                'captures' => $freshCaptures->map(function ($c) { return $c->toArray(); })->all(),
                'external' => $external,
            ],
        ], 201);
    }

    /**
     * List checking sessions (semua user untuk admin, milik sendiri untuk operator).
     * Mendukung filter ?q=, ?verdict=PASS|FAIL|PENDING, ?date_scope=today|all, ?reference_id=.
     *
     * GET /api/check/sessions
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $perPage = (int) $request->query('per_page', 10);
        $perPage = max(1, min(50, $perPage));
        $tz = 'Asia/Jakarta';

        $query = CheckingSession::withCount('captures')
            ->with([
                'reference:id,name,template_name,template_id',
                'manualReference:id,name,sheet_count,is_preset',
                'user:id,name,nik',
                'captures:id,checking_session_id,slot_number,status,compare_verdict,compare_match,compare_score,compare_confidence,processing_time_seconds,ocr_confidence,manual_corrected,text_edited_by_name,image_purged_at',
            ]);

        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $testMode = strtolower(trim((string) $request->query('test_mode', 'production')));
        if ($testMode === 'manual') {
            $query->where('is_manual_test', true);
        } elseif ($testMode !== 'all') {
            $query->where('is_manual_test', false);
        }

        if ($request->filled('reference_id')) {
            $query->where('reference_id', (int) $request->query('reference_id'));
        }
        if ($request->filled('manual_reference_id')) {
            $query->where('manual_reference_id', (int) $request->query('manual_reference_id'));
        }

        $verdictFilter = strtoupper(trim((string) $request->query('verdict', '')));
        if ($verdictFilter === 'PASS') {
            $query->where('compare_status', 'match');
        } elseif ($verdictFilter === 'FAIL') {
            $query->whereIn('compare_status', ['mismatch', 'partial']);
        } elseif ($verdictFilter === 'PENDING') {
            $query->where(function ($w) {
                $w->whereNull('compare_status')
                  ->orWhereNotIn('compare_status', ['match', 'mismatch', 'partial']);
            });
        }

        $dateScope = strtolower(trim((string) $request->query('date_scope', 'all')));
        if ($dateScope === 'today') {
            $startOfDay = \Illuminate\Support\Carbon::now($tz)->startOfDay()->setTimezone(config('app.timezone'));
            $query->where('created_at', '>=', $startOfDay);
        }

        if ($request->boolean('manual_corrected', false)) {
            $query->whereHas('captures', function ($cq) {
                $cq->where('manual_corrected', true);
            });
        }

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(function ($w) use ($like, $user) {
                $w->where('batch_code', 'like', $like)
                  ->orWhere('set_code', 'like', $like)
                  ->orWhere('template_name', 'like', $like)
                  ->orWhere('template_id', 'like', $like)
                  ->orWhereHas('reference', function ($rq) use ($like) {
                      $rq->where('name', 'like', $like)
                         ->orWhere('template_name', 'like', $like);
                  })
                  ->orWhereHas('manualReference', function ($mq) use ($like) {
                      $mq->where('name', 'like', $like);
                  });
                if ($user->role === 'admin') {
                    $w->orWhereHas('user', function ($uq) use ($like) {
                        $uq->where('name', 'like', $like)
                           ->orWhere('nik', 'like', $like);
                    });
                }
            });
        }

        $sessions = $query->latest()->orderByDesc('id')->paginate($perPage);

        $items = collect($sessions->items())->map(function ($s) use ($tz) {
            $arr = $s->toArray();
            $verdict = 'PENDING';
            if ($s->compare_status === 'match') {
                $verdict = 'PASS';
            } elseif (in_array($s->compare_status, ['mismatch', 'partial'], true)) {
                $verdict = 'FAIL';
            }
            $local = $s->created_at ? $s->created_at->copy()->setTimezone($tz) : null;

            $passedSlots = 0;
            $failedSlots = 0;
            $skippedSlots = 0;
            $pendingSlots = 0;
            $scoreSum = 0.0;
            $scoreCount = 0;
            $ocrConfSum = 0.0;
            $ocrConfCount = 0;
            $manualCorrectedCount = 0;

            foreach ($s->captures as $c) {
                if (!empty($c->manual_corrected)) {
                    $manualCorrectedCount++;
                }
                $cv = strtoupper(trim((string) ($c->compare_verdict ?? '')));
                if ($cv === '' && $c->compare_match !== null) {
                    $cv = $c->compare_match ? 'PASS' : 'FAIL';
                }
                if ($cv === 'PASS') {
                    $passedSlots++;
                } elseif ($cv === 'FAIL') {
                    $failedSlots++;
                } elseif ($cv === 'SKIP') {
                    $skippedSlots++;
                } else {
                    $pendingSlots++;
                }

                $sc = $c->compare_score ?? $c->compare_confidence;
                if ($sc !== null && is_numeric($sc)) {
                    $scoreSum += (float) $sc;
                    $scoreCount++;
                }
                if ($c->ocr_confidence !== null && is_numeric($c->ocr_confidence)) {
                    $ocrConfSum += (float) $c->ocr_confidence;
                    $ocrConfCount++;
                }
            }

            $arr['verdict'] = $verdict;
            $arr['is_manual_test'] = (bool) $s->is_manual_test;
            $arr['input_source'] = $s->input_source ?: 'camera';
            $arr['manual_reference_id'] = $s->manual_reference_id;
            $arr['manual_reference_name'] = $s->manualReference ? $s->manualReference->name : null;
            $arr['created_at_date'] = $local ? $local->format('d M Y') : '-';
            $arr['created_at_time'] = $local ? $local->format('H:i') : '-';
            $arr['created_at_human'] = $local ? $local->locale('id')->diffForHumans() : '-';
            if ($s->is_manual_test) {
                $arr['reference_name'] = $s->manualReference
                    ? $s->manualReference->name
                    : ($s->template_name ?: 'Reference Manual dihapus');
            } else {
                $arr['reference_name'] = $s->reference
                    ? ($s->reference->name ?: ($s->reference->template_name ?: 'Acuan #' . $s->reference->id))
                    : 'Acuan sudah dihapus';
            }
            $arr['operator_name'] = $s->user ? $s->user->name : null;
            $arr['operator_nik'] = $s->user ? $s->user->nik : null;
            $arr['slot_summary'] = [
                'passed'             => $passedSlots,
                'failed'             => $failedSlots,
                'skipped'            => $skippedSlots,
                'pending'            => $pendingSlots,
                'avg_score'              => $scoreCount > 0 ? round($scoreSum / $scoreCount, 4) : null,
                'avg_ocr_confidence'     => $ocrConfCount > 0 ? round($ocrConfSum / $ocrConfCount, 4) : null,
                'manual_corrected_count' => $manualCorrectedCount,
            ];
            return $arr;
        })->all();

        return response()->json([
            'success' => true,
            'data'    => $items,
            'meta'    => [
                'current_page' => $sessions->currentPage(),
                'per_page'     => $sessions->perPage(),
                'total'        => $sessions->total(),
                'last_page'    => $sessions->lastPage(),
            ],
        ], 200);
    }

    /**
     * Stream gambar hasil capture check (milik user atau admin).
     * GET /api/check/captures/{capture}/image
     */
    public function image(Request $request, $id)
    {
        $capture = CheckCapture::find($id);
        if (!$capture) {
            return response()->json([
                'success' => false,
                'message' => 'Capture tidak ditemukan',
            ], 404);
        }

        $user = $request->user();
        if ($user->role !== 'admin' && (int) $capture->user_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak',
            ], 403);
        }

        if ($capture->image_purged_at || empty($capture->image_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Gambar telah dihapus sesuai kebijakan retensi',
            ], 404);
        }

        $diskName = config('filesystems.captures_disk', 'captures');
        $disk = Storage::disk($diskName);
        if (!$disk->exists($capture->image_path)) {
            $fallbackDisk = Storage::disk('local');
            if ($fallbackDisk->exists($capture->image_path)) {
                $disk = $fallbackDisk;
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'File gambar tidak tersedia di penyimpanan',
                ], 404);
            }
        }

        $absolute = $disk->path($capture->image_path);
        if (is_readable($absolute)) {
            return response()->file($absolute, [
                'Cache-Control'       => 'private, max-age=3600',
                'Content-Disposition' => 'inline; filename="' . basename($absolute) . '"',
            ]);
        }

        return response($disk->get($capture->image_path), 200, [
            'Content-Type'        => $capture->mime_type ?: 'image/jpeg',
            'Cache-Control'       => 'private, max-age=3600',
            'Content-Disposition' => 'inline; filename="' . basename($capture->image_path) . '"',
        ]);
    }

    /**
     * Show single checking session with its captures (1 new, compat 4-5).
     *
     * GET /api/check/sessions/{session}
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();
        $sessionQuery = CheckingSession::with(['captures' => function ($q) {
            $q->orderBy('slot_number');
        }, 'reference', 'reference.ocrResult', 'manualReference', 'manualReference.sheets', 'user:id,name,nik']);

        if ($user->role !== 'admin') {
            $sessionQuery->where('user_id', $user->id);
        }

        $session = $sessionQuery->find($id);

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'Checking session tidak ditemukan',
            ], 404);
        }

        // Fallback PULL sync: jika webhook callback tertunda/gagal, tarik hasil dari FastAPI
        // (GET /api/check/ocr/{batch_code}) dan simpan ke check_captures + checking_sessions.
        if (CheckOcrSyncService::pullMissingResultsFromFastApi($session)) {
            $session->refresh();
            $session->load(['captures' => function ($q) {
                $q->orderBy('slot_number');
            }, 'reference', 'reference.ocrResult', 'user:id,name,nik']);
        }

        $appendCaptureDisplayFields = function (array $arr, CheckCapture $c): array {
            $hasImage = !$c->image_purged_at && !empty($c->image_path);
            $arr['image_purged'] = (bool) $c->image_purged_at;
            $arr['image_url'] = $hasImage ? ('/api/check/captures/' . $c->id . '/image') : null;

            // Fallback dari kolom DB apabila cache slot (TTL 5 menit) sudah kedaluwarsa.
            if (!isset($arr['icon_summary'])) {
                if (is_array($c->icon_summary_json) && !empty($c->icon_summary_json)) {
                    $arr['icon_summary'] = $c->icon_summary_json;
                } elseif ($c->icon_labels_text !== null || $c->icon_count !== null) {
                    $arr['icon_summary'] = [
                        'icon_count'     => (int) ($c->icon_count ?? 0),
                        'formatted_text' => $c->icon_labels_text ?? '[]',
                    ];
                }
            }
            if (!isset($arr['visual_checks']) && is_array($c->visual_checks_json) && !empty($c->visual_checks_json)) {
                $arr['visual_checks'] = $c->visual_checks_json;
            }
            if (!isset($arr['similarity']) && ($c->compare_verdict !== null || $c->compare_score !== null || $c->compare_match !== null)) {
                $verdict = $c->compare_verdict ?: ($c->compare_match !== null ? ($c->compare_match ? 'PASS' : 'FAIL') : null);
                $vc = is_array($c->visual_checks_json) ? $c->visual_checks_json : [];
                $simFallback = [
                    'verdict'        => $verdict,
                    'score'          => $c->compare_score ?? $c->compare_confidence,
                    'compare_engine' => $c->compare_engine ?? $c->compare_model ?? null,
                    'critical_count' => $c->critical_diff_count,
                    'minor_count'    => $c->minor_diff_count,
                    'total_diffs'    => $c->total_diffs,
                    'gemini_diffs'   => $c->gemini_diffs_json,
                    'reason'         => $c->compare_notes,
                    'from_db'        => true,
                ];
                if ($c->icon_match !== null) {
                    $simFallback['icon_match'] = (bool) $c->icon_match;
                    $simFallback['icon_diff'] = !$c->icon_match;
                } elseif (array_key_exists('icon_match', $vc) && $vc['icon_match'] !== null) {
                    $simFallback['icon_match'] = (bool) $vc['icon_match'];
                    $simFallback['icon_diff'] = !$vc['icon_match'];
                }
                if ($c->icon_score !== null) {
                    $simFallback['icon_score'] = (float) $c->icon_score;
                } elseif (isset($vc['icon_score'])) {
                    $simFallback['icon_score'] = (float) $vc['icon_score'];
                }
                if (isset($vc['bold_match']) && $vc['bold_match'] === false) {
                    $simFallback['bold_diff'] = true;
                }
                $arr['similarity'] = $simFallback;
            }

            return $arr;
        };

        // Merge compare batch dari Cache (tanpa migration) agar polling Browser baca is_match
        $batch = $session->batch_code;
        $compareBatch = Cache::get('check:compare:batch:' . $batch);
        if ($compareBatch && isset($compareBatch['results']) && is_array($compareBatch['results'])) {
            $bySlot = collect($compareBatch['results'])->keyBy('slot');
            $capsArray = $session->captures->map(function ($c) use ($bySlot, $batch, $appendCaptureDisplayFields) {
                $arr = $c->toArray();
                $r = $bySlot->get($c->slot_number);
                if ($r) {
                    $arr['is_match'] = $r['is_match'] ?? null;
                    $arr['confidence_score'] = $r['confidence_score'] ?? null;
                    $arr['compare_notes'] = $r['notes'] ?? null;
                    $arr['notes'] = $r['notes'] ?? null;
                    $arr['compare_file_name'] = $r['file_name'] ?? null;
                    $arr['compare_result'] = $r;
                }
                // COMPARE_TEXT_SIMILARITY_PLAN (2026-09-12): merge similarity dari cache slot.
                // REVIEW_FLOW_COMPARE_FRONT_BACK_PLAN (2026-10-05): + side per sisi.
                // FIX_WRONG_REFERENCE (2026-10-07): + ref_source diagnostik.
                // PLAN_GEMINI_API_TEXT_COMPARE (2026-10-07): similarity kini
                // membawa compare_engine/gemini_diffs/critical/minor (aditif,
                // diteruskan apa adanya — kolom DB audit ikut via toArray()).
                $sim = Cache::get('check:ocr:result:' . $batch . ':' . $c->slot_number);
                if (is_array($sim)) {
                    if (isset($sim['similarity'])) {
                        $arr['similarity'] = $sim['similarity'];
                    }
                    if (array_key_exists('icon_summary', $sim)) {
                        $arr['icon_summary'] = $sim['icon_summary'];
                    }
                    if (array_key_exists('visual_checks', $sim)) {
                        $arr['visual_checks'] = $sim['visual_checks'];
                    }
                    // PLAN_COMPARE_PARAGRAPH_GLOBAL (2026-10-07): teruskan blok kata.
                    if (array_key_exists('perbandingan', $sim)) {
                        $arr['perbandingan'] = $sim['perbandingan'];
                    }
                    $arr['side'] = $sim['side'] ?? 'unknown';
                    $arr['ref_source'] = $sim['ref_source'] ?? null;
                    $arr['reference_excerpt'] = $sim['reference_excerpt'] ?? null;
                    // PROGRESSIVE (2026-10-09): teruskan event/progress/is_final
                    // agar check.js render progres hidup per slot (1/4 → 4/4).
                    if (array_key_exists('event', $sim)) {
                        $arr['event'] = $sim['event'];
                    }
                    if (array_key_exists('progress', $sim)) {
                        $arr['progress'] = $sim['progress'];
                    }
                    if (array_key_exists('is_final', $sim)) {
                        $arr['is_final'] = $sim['is_final'];
                    }
                }
                return $appendCaptureDisplayFields($arr, $c);
            })->all();
            $sessionArray = $session->toArray();
            $sessionArray['compare_batch'] = $compareBatch;
            // PROGRESSIVE (2026-10-09): ringkasan akhir batch (event batch_completed).
            $ocrBatchSummary = Cache::get('check:ocr:batch_summary:' . $batch);
            if (is_array($ocrBatchSummary)) {
                $sessionArray['ocr_batch_summary'] = $ocrBatchSummary;
            }
            return response()->json([
                'success' => true,
                'data'    => [
                    'session'          => $sessionArray,
                    'captures'         => $capsArray,
                    'reference'        => $session->reference ? array_merge($session->reference->toArray(), ['ocr_result' => $session->reference->ocrResult ? $session->reference->ocrResult->toArray() : null]) : null,
                    'manual_reference' => $session->manualReference ? array_merge($session->manualReference->toArray(), ['sheets' => $session->manualReference->sheets->toArray()]) : null,
                    'compare_batch'    => $compareBatch,
                    'ocr_batch_summary' => $ocrBatchSummary,
                ],
            ], 200);
        }

        // Fallback: inject alias FLAT agar kontrak cocok dengan check.js polling
        // (c.is_match / c.confidence_score / c.notes). Alias hanya dipasang bila
        // kolom compare_* NON-NULL — key absen = data belum ada, sehingga kondisi
        // hasNew di browser tidak terpicu dini oleh null (bug undefined 2026-09-10).
        $capsArray = $session->captures->map(function ($c) use ($session, $appendCaptureDisplayFields) {
            $arr = $c->toArray();
            if ($c->compare_match !== null) {
                $arr['is_match'] = (bool) $c->compare_match;
            }
            if ($c->compare_confidence !== null) {
                $arr['confidence_score'] = (float) $c->compare_confidence;
            }
            if ($c->compare_notes !== null) {
                $arr['notes'] = $c->compare_notes;
            }
            // COMPARE_TEXT_SIMILARITY_PLAN (2026-09-12): merge similarity dari cache slot.
            // REVIEW_FLOW_COMPARE_FRONT_BACK_PLAN (2026-10-05): + side per sisi.
            // FIX_WRONG_REFERENCE (2026-10-07): + ref_source diagnostik.
            // PLAN_GEMINI_API_TEXT_COMPARE (2026-10-07): similarity kini
            // membawa compare_engine/gemini_diffs/critical/minor (aditif).
            $sim = Cache::get('check:ocr:result:' . $session->batch_code . ':' . $c->slot_number);
            if (is_array($sim)) {
                if (isset($sim['similarity'])) {
                    $arr['similarity'] = $sim['similarity'];
                }
                if (array_key_exists('icon_summary', $sim)) {
                    $arr['icon_summary'] = $sim['icon_summary'];
                }
                if (array_key_exists('visual_checks', $sim)) {
                    $arr['visual_checks'] = $sim['visual_checks'];
                }
                // PLAN_COMPARE_PARAGRAPH_GLOBAL (2026-10-07): teruskan blok kata.
                if (array_key_exists('perbandingan', $sim)) {
                    $arr['perbandingan'] = $sim['perbandingan'];
                }
                $arr['side'] = $sim['side'] ?? 'unknown';
                $arr['ref_source'] = $sim['ref_source'] ?? null;
                $arr['reference_excerpt'] = $sim['reference_excerpt'] ?? null;
                // PROGRESSIVE (2026-10-09): teruskan event/progress/is_final.
                if (array_key_exists('event', $sim)) {
                    $arr['event'] = $sim['event'];
                }
                if (array_key_exists('progress', $sim)) {
                    $arr['progress'] = $sim['progress'];
                }
                if (array_key_exists('is_final', $sim)) {
                    $arr['is_final'] = $sim['is_final'];
                }
            }
            return $appendCaptureDisplayFields($arr, $c);
        })->all();

        // PROGRESSIVE (2026-10-09): ringkasan akhir batch untuk polling browser.
        $ocrBatchSummary = Cache::get('check:ocr:batch_summary:' . $session->batch_code);
        $sessionArray = $session->toArray();
        if (is_array($ocrBatchSummary)) {
            $sessionArray['ocr_batch_summary'] = $ocrBatchSummary;
        }
        $ocrConfs = $session->captures->pluck('ocr_confidence')->filter(function ($v) {
            return $v !== null && is_numeric($v);
        })->map(function ($v) {
            return (float) $v;
        })->values();
        $sessionArray['avg_ocr_confidence'] = $ocrConfs->isNotEmpty() ? round($ocrConfs->avg(), 4) : null;
        if ($session->external_dispatched_at && $session->compared_at) {
            $sessionArray['roundtrip_seconds'] = max(0, $session->compared_at->diffInSeconds($session->external_dispatched_at));
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'session'           => $sessionArray,
                'captures'          => $capsArray,
                'reference'         => $session->reference ? array_merge($session->reference->toArray(), ['ocr_result' => $session->reference->ocrResult ? $session->reference->ocrResult->toArray() : null]) : null,
                'manual_reference'  => $session->manualReference ? array_merge($session->manualReference->toArray(), ['sheets' => $session->manualReference->sheets->toArray()]) : null,
                'ocr_batch_summary' => $ocrBatchSummary,
            ],
        ], 200);
    }

    /**
     * Trigger OCR for 4 labels batch → FastAPI OCR → callback console log (was 5, compat 4-5).
     *
     * POST /api/check/sessions/{session}/process
     * Fase console log: hanya queue Job, callback 1× (compat sampai 5×) akan Log::info [CHECK CALLBACK] di pail.
     */
    public function process(Request $request, $id)
    {
        $session = CheckingSession::with(['captures' => function ($q) {
            $q->orderBy('slot_number');
        }])
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'Checking session tidak ditemukan',
            ], 404);
        }

        // Fallback PULL sync: jika webhook callback tertunda/gagal, tarik hasil dari FastAPI
        // (GET /api/check/ocr/{batch_code}) dan simpan ke check_captures + checking_sessions.
        if (CheckOcrSyncService::pullMissingResultsFromFastApi($session)) {
            $session->refresh();
            $session->load(['captures' => function ($q) {
                $q->orderBy('slot_number');
            }, 'reference', 'reference.ocrResult', 'user:id,name,nik']);
        }

        // Guard acuan aktif per-user: hanya wajib untuk sesi produksi (sesi uji Reference Manual tidak butuh acuan aktif produksi)
        if (!$session->is_manual_test && !ActiveReferenceService::hasActiveReference((int) $request->user()->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada Reference acuan aktif. Buat atau aktifkan dulu lewat menu Reference → Choose Label Reference → Gunakan.',
            ], 422);
        }

        $captureCount = $session->captures ? $session->captures->count() : 0;
        if (empty($session->captures) || !in_array($captureCount, [1,4,5], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Batch harus 1 label (compat 4-5)',
            ], 422);
        }

        if ($session->external_status !== 'sent') {
            return response()->json([
                'success' => false,
                'message' => 'Gambar belum tersimpan di FastAPI (external_status=' . $session->external_status . ') — tunggu atau Retry',
            ], 422);
        }

        // Idempotency: dedup 120s via Cache
        $cacheKey = 'check:ocr:processing:' . $session->id;
        if (Cache::has($cacheKey)) {
            return response()->json([
                'success' => true,
                'message' => 'OCR already queued — cek console log',
                'data'    => [
                    'session'    => $session->toArray(),
                    'batch_code' => $session->batch_code,
                    'status'     => 'processing',
                ],
            ], 200);
        }

        try {
            \App\Jobs\ProcessCheckOcrJob::dispatch($session->id);
            Cache::put($cacheKey, true, 120);

            Log::info('[CHECK] Process queued', [
                'session_id' => $session->id,
                'batch_code' => $session->batch_code,
                'user_id'    => $request->user()->id,
            ]);

            $cnt = $session->captures->count();
            // Jika sync, ambil Cache batch yang baru diisi Job (untuk console.log langsung)
            $fastapiResult = null;
            if (config('queue.default') === 'sync') {
                $fastapiResult = Cache::get('check:compare:batch:' . $session->batch_code);
            }

            return response()->json([
                'success' => true,
                'message' => 'OCR queued — ' . $cnt . ' labels processing, cek console log (php artisan pail --filter=CHECK)',
                'data'    => [
                    'session'    => $session->fresh()->toArray(),
                    'batch_code' => $session->batch_code,
                    'status'     => 'processing',
                ],
                'fastapi_result' => $fastapiResult,
            ], 200);
        } catch (\Exception $e) {
            Log::error('[CHECK] Process dispatch failed', ['session_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal queue OCR',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Retry forward batch to external FastAPI.
     *
     * POST /api/check/sessions/{session}/retry-external
     */
    public function retryExternal(Request $request, $id)
    {
        $session = CheckingSession::where('user_id', $request->user()->id)->find($id);

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'Checking session tidak ditemukan',
            ], 404);
        }

        // Fallback PULL sync: jika webhook callback tertunda/gagal, tarik hasil dari FastAPI
        // (GET /api/check/ocr/{batch_code}) dan simpan ke check_captures + checking_sessions.
        if (CheckOcrSyncService::pullMissingResultsFromFastApi($session)) {
            $session->refresh();
            $session->load(['captures' => function ($q) {
                $q->orderBy('slot_number');
            }, 'reference', 'reference.ocrResult', 'user:id,name,nik']);
        }

        if ($session->external_status === 'sent') {
            return response()->json([
                'success' => true,
                'message' => 'Already sent to external',
                'data'    => ['session' => $session->toArray()],
            ], 200);
        }

        try {
            \App\Jobs\ProcessCheckExternalForwardJob::dispatch($session->id);
            $session->update(['external_status' => 'queued', 'external_error' => null]);

            return response()->json([
                'success' => true,
                'message' => 'Retry queued',
                'data'    => ['session' => $session->fresh()->toArray()],
            ], 200);
        } catch (\Exception $e) {
            Log::error('[CHECK] retry dispatch failed', ['session_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal queue retry',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Compare similarity Front-vs-Front & Back-vs-Back (4 pairs) — Phase 1 stub.
     *
     * POST /api/check/sessions/{session}/compare-similarity
     * Content-Type: application/json
     * Auth: sanctum
     */
    public function compareSimilarity(Request $request, $id)
    {
        $session = CheckingSession::where('user_id', $request->user()->id)->find($id);

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'Checking session tidak ditemukan',
            ], 404);
        }

        // Fallback PULL sync: jika webhook callback tertunda/gagal, tarik hasil dari FastAPI
        // (GET /api/check/ocr/{batch_code}) dan simpan ke check_captures + checking_sessions.
        if (CheckOcrSyncService::pullMissingResultsFromFastApi($session)) {
            $session->refresh();
            $session->load(['captures' => function ($q) {
                $q->orderBy('slot_number');
            }, 'reference', 'reference.ocrResult', 'user:id,name,nik']);
        }

        $validated = $request->validate([
            'batch_code' => 'nullable|string|max:40',
            'pairs'      => 'nullable|array|max:4',
            'pairs.*.side' => 'nullable|in:front,back',
            'pairs.*.idx'  => 'nullable|integer|min:1|max:2',
            'threshold'  => 'nullable|numeric|min:0|max:1',
            'weights'    => 'nullable|array',
        ]);

        $batchCode = $validated['batch_code'] ?? $session->batch_code;

        // Build 4 pairs default (F1,F2,B1,B2) jika tidak dikirim
        $pairsIn = $validated['pairs'] ?? [];
        $pairsOut = [];
        $sidesIdx = [
            ['side'=>'front','idx'=>1],
            ['side'=>'front','idx'=>2],
            ['side'=>'back','idx'=>1],
            ['side'=>'back','idx'=>2],
        ];

        foreach ($sidesIdx as $def) {
            $p = null;
            foreach ($pairsIn as $pi) {
                if (($pi['side'] ?? null) === $def['side'] && ($pi['idx'] ?? null) === $def['idx']) {
                    $p = $pi; break;
                }
            }
            $side = $def['side'];
            $idx  = $def['idx'];
            // Stub verdict deterministik ringan (PASS) — Phase 1, non-breaking
            $sim = 0.93;
            $verdict = 'PASS';
            $pairsOut[] = [
                'side'           => $side,
                'idx'            => $idx,
                'ref_id'         => $p['ref_id'] ?? null,
                'prod_filename'  => $p['prod_filename'] ?? null,
                'similarity'     => round($sim, 3),
                'verdict'        => $verdict,
                'text_sim'       => 0.96,
                'layout_sim'     => 0.88,
                'image_sim'      => 0.90,
                'reason'         => 'stub_phase1',
            ];
        }

        $pass = collect($pairsOut)->where('verdict','PASS')->count();
        $fail = collect($pairsOut)->where('verdict','FAIL')->count();
        $skip = collect($pairsOut)->where('verdict','SKIP')->count();
        $err  = collect($pairsOut)->where('verdict','ERROR')->count();

        // Pindahkan file capture ke folder verdict (pass/failed)
        $sessionVerdict = ($fail === 0 && $err === 0 && $pass > 0) ? 'PASS' : 'FAIL';
        try {
            CheckStoragePath::moveSessionCapturesToVerdict($session, $sessionVerdict);
        } catch (\Exception $e) {
            Log::warning('[CHECK] moveSessionCapturesToVerdict in compareSimilarity failed', [
                'session_id' => $session->id,
                'error'      => $e->getMessage(),
            ]);
        }

        Log::info('[CHECK] compare-similarity stub', [
            'session_id' => $session->id,
            'batch_code' => $batchCode,
            'pairs'      => count($pairsOut),
            'verdicts'   => ['pass'=>$pass,'fail'=>$fail,'skip'=>$skip,'error'=>$err],
        ]);

        return response()->json([
            'success'       => true,
            'batch_code'    => $batchCode,
            'compare_status'=> 'completed',
            'pairs'         => $pairsOut,
            'elapsed_ms'    => 120,
            'summary'       => ['total'=>count($pairsOut),'pass'=>$pass,'fail'=>$fail,'skip'=>$skip,'error'=>$err],
        ], 200);
    }

    /**
     * Agregasi status & verdict 1 set pemeriksaan multi-lembar.
     * GET /api/check/sets/{set_code}
     * Jika 1 lembar memiliki >1 sesi (retake), sesi terbaru per sheet_no yang dipakai.
     */
    public function showSet(Request $request, string $setCode)
    {
        $code = substr(trim($setCode), 0, 64);
        if ($code === '' || !preg_match('/^[A-Za-z0-9\-_]+$/', $code)) {
            return response()->json([
                'success' => false,
                'message' => 'Set code tidak valid',
            ], 422);
        }

        $sessionsQuery = CheckingSession::with(['captures' => function ($q) {
            $q->orderBy('slot_number');
        }, 'reference'])
            ->forSet($code)
            ->orderBy('id');

        if ($request->user()->role !== 'admin') {
            $sessionsQuery->where('user_id', $request->user()->id);
        }

        $sessions = $sessionsQuery->get();

        if ($sessions->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Set pemeriksaan tidak ditemukan',
            ], 404);
        }

        // Ambil sesi terbaru per sheet_no (mendukung retake ulang pada lembar tertentu).
        $latestBySheet = [];
        $declaredSheetCount = 1;
        foreach ($sessions as $s) {
            $sNo = max(1, (int) ($s->sheet_no ?? 1));
            $declaredSheetCount = max($declaredSheetCount, (int) ($s->sheet_count ?? 1), $sNo);
            $latestBySheet[$sNo] = $s;
        }
        ksort($latestBySheet);

        $sheets = [];
        $completedSheets = 0;
        $passedSheets = 0;
        $failedSheets = 0;
        $hasAnyFail = false;

        foreach ($latestBySheet as $sNo => $s) {
            $passedSlots = 0;
            $failedSlots = 0;
            $pendingSlots = 0;
            $skippedSlots = 0;
            $capturesOut = [];

            foreach ($s->captures as $cap) {
                $slotVerdict = null;
                $cv = strtoupper(trim((string) ($cap->compare_verdict ?? '')));
                if (in_array($cv, ['PASS', 'FAIL', 'SKIP'], true)) {
                    $slotVerdict = $cv;
                } elseif ($cap->compare_match !== null) {
                    $slotVerdict = $cap->compare_match ? 'PASS' : 'FAIL';
                } else {
                    $sim = Cache::get('check:ocr:result:' . $s->batch_code . ':' . $cap->slot_number);
                    if (is_array($sim)) {
                        $sv = strtoupper(trim((string) ($sim['similarity']['verdict'] ?? '')));
                        if (in_array($sv, ['PASS', 'FAIL', 'SKIP'], true)) {
                            $slotVerdict = $sv;
                        } elseif (isset($sim['is_match'])) {
                            $slotVerdict = $sim['is_match'] ? 'PASS' : 'FAIL';
                        }
                    }
                }

                if ($slotVerdict === 'PASS') {
                    $passedSlots++;
                } elseif ($slotVerdict === 'FAIL') {
                    $failedSlots++;
                } elseif ($slotVerdict === 'SKIP') {
                    $skippedSlots++;
                } else {
                    $pendingSlots++;
                }

                $capturesOut[] = [
                    'id'                      => $cap->id,
                    'slot_number'             => (int) $cap->slot_number,
                    'status'                  => $cap->status,
                    'verdict'                 => $slotVerdict ?? 'PENDING',
                    'compare_score'           => $cap->compare_score,
                    'processing_time_seconds' => $cap->processing_time_seconds,
                    'ocr_confidence'          => $cap->ocr_confidence,
                ];
            }

            $totalSlots = count($capturesOut);
            $sheetVerdict = 'PENDING';
            if ($failedSlots > 0) {
                $sheetVerdict = 'FAIL';
                $hasAnyFail = true;
                if ($pendingSlots === 0) {
                    $completedSheets++;
                    $failedSheets++;
                }
            } elseif ($totalSlots > 0 && $pendingSlots === 0) {
                $sheetVerdict = 'PASS';
                $completedSheets++;
                $passedSheets++;
            }

            $sheets[] = [
                'sheet_no'                      => $sNo,
                'session_id'                    => $s->id,
                'batch_code'                    => $s->batch_code,
                'reference_id'                  => $s->reference_id,
                'verdict'                       => $sheetVerdict,
                'processing_time_total_seconds' => $s->processing_time_total_seconds,
                'split_preview_time_seconds'    => $s->split_preview_time_seconds,
                'total_slots'                   => $totalSlots,
                'passed_slots'  => $passedSlots,
                'failed_slots'  => $failedSlots,
                'skipped_slots' => $skippedSlots,
                'pending_slots' => $pendingSlots,
                'captures'      => $capturesOut,
            ];
        }

        $setStatus = ($completedSheets >= $declaredSheetCount) ? 'completed' : 'in_progress';
        $setVerdict = 'PENDING';
        if ($setStatus === 'completed') {
            $setVerdict = ($failedSheets > 0) ? 'FAIL' : 'PASS';
        }

        $firstSession = $sessions->first();
        return response()->json([
            'success' => true,
            'data'    => [
                'set_code'            => $code,
                'is_manual_test'      => (bool) ($firstSession ? $firstSession->is_manual_test : false),
                'manual_reference_id' => $firstSession ? $firstSession->manual_reference_id : null,
                'input_source'        => $firstSession ? ($firstSession->input_source ?: 'camera') : 'camera',
                'sheet_count'         => $declaredSheetCount,
                'captured_sheets'  => count($sheets),
                'completed_sheets' => $completedSheets,
                'passed_sheets'    => $passedSheets,
                'failed_sheets'    => $failedSheets,
                'has_any_fail'     => $hasAnyFail,
                'set_status'       => $setStatus,
                'set_verdict'      => $setVerdict,
                'sheets'           => $sheets,
            ],
        ], 200);
    }

    /**
     * Auto-deteksi kategori Reference dari Pool Aktif berdasarkan hasil teks & ikon split-preview.
     *
     * POST /api/check/detect-reference
     */
    public function detectReference(Request $request, ReferenceMatcherClient $matcher)
    {
        $validated = $request->validate([
            'slot_texts'           => 'required|array',
            'slot_texts.front1'    => 'nullable|string|max:20000',
            'slot_texts.front2'    => 'nullable|string|max:20000',
            'slot_texts.back1'     => 'nullable|string|max:20000',
            'slot_texts.back2'     => 'nullable|string|max:20000',
            'slot_icons'           => 'nullable|array',
            'candidate_set_keys'   => 'nullable|array|max:15',
            'candidate_set_keys.*' => 'required|string|max:64|regex:/^[A-Za-z0-9\-_]+$/',
        ]);

        $uid = (int) $request->user()->id;
        $requestedKeys = $validated['candidate_set_keys'] ?? null;
        $setKeys = !empty($requestedKeys)
            ? array_values(array_unique(array_map('strval', $requestedKeys)))
            : ActiveReferenceService::getActivePoolSetKeys($uid, true);

        $candidates = [];
        $metaByKey = [];
        foreach ($setKeys as $sk) {
            $cand = ActiveReferenceService::buildSheetOneMatchCandidate($sk);
            if ($cand) {
                $canonKey = $cand['set_key'];
                if (!isset($metaByKey[$canonKey])) {
                    $metaByKey[$canonKey] = $cand;
                    $candidates[] = [
                        'set_key'        => $canonKey,
                        'name'           => $cand['name'],
                        'sheet_count'    => $cand['sheet_count'],
                        'match_keywords' => $cand['match_keywords'],
                        'slots'          => $cand['slots'],
                        'icons'          => $cand['icons'],
                    ];
                }
            }
        }

        if (empty($candidates)) {
            return response()->json([
                'success' => false,
                'error'   => 'no_active_reference',
                'message' => 'Belum ada Reference aktif di Pool. Pilih atau aktifkan minimal 1 Reference terlebih dahulu.',
            ], 422);
        }

        // Fast-path: jika Pool hanya berisi 1 set, langsung kembalikan tanpa panggil FastAPI (0 ms overhead).
        if (count($candidates) === 1) {
            $only = $candidates[0];
            $meta = $metaByKey[$only['set_key']];
            $fullRef = ActiveReferenceService::buildFullSetPayloadForSetKey($only['set_key'], $uid);

            return response()->json([
                'success' => true,
                'data'    => [
                    'status'            => 'single_active',
                    'matched_set_key'   => $only['set_key'],
                    'confidence'        => 1.0,
                    'margin'            => 1.0,
                    'pool_count'        => 1,
                    'matched_reference' => $fullRef,
                    'candidates'        => [[
                        'set_key'      => $only['set_key'],
                        'reference_id' => $meta['reference_id'],
                        'name'         => $meta['name'],
                        'template_id'  => $meta['template_id'],
                        'sheet_count'  => $meta['sheet_count'],
                        'score'        => 1.0,
                    ]],
                ],
            ], 200);
        }

        $slotTexts = [
            'front1' => (string) ($validated['slot_texts']['front1'] ?? ''),
            'front2' => (string) ($validated['slot_texts']['front2'] ?? ''),
            'back1'  => (string) ($validated['slot_texts']['back1'] ?? ''),
            'back2'  => (string) ($validated['slot_texts']['back2'] ?? ''),
        ];
        $slotIcons = $validated['slot_icons'] ?? null;

        $res = $matcher->matchReference($slotTexts, $candidates, $slotIcons);

        if (!$res['success'] || empty($res['data'])) {
            $fallbackCandidates = array_map(function ($c) use ($metaByKey) {
                $m = $metaByKey[$c['set_key']] ?? [];
                return [
                    'set_key'      => $c['set_key'],
                    'reference_id' => $m['reference_id'] ?? null,
                    'name'         => $c['name'],
                    'template_id'  => $m['template_id'] ?? '-',
                    'sheet_count'  => $c['sheet_count'],
                    'score'        => null,
                ];
            }, $candidates);

            return response()->json([
                'success' => true,
                'data'    => [
                    'status'            => 'fallback_manual',
                    'matched_set_key'   => null,
                    'confidence'        => 0.0,
                    'margin'            => 0.0,
                    'pool_count'        => count($candidates),
                    'fallback_reason'   => $res['error'] ?? 'FastAPI matcher unavailable',
                    'matched_reference' => null,
                    'candidates'        => $fallbackCandidates,
                ],
            ], 200);
        }

        $matchData = $res['data'];
        $status = (string) ($matchData['status'] ?? 'unknown');
        $matchedKey = $matchData['matched_set_key'] ?? null;

        $enrichedCandidates = [];
        foreach (($matchData['candidates'] ?? []) as $candOut) {
            $sk = $candOut['set_key'] ?? '';
            $meta = $metaByKey[$sk] ?? [];
            $enrichedCandidates[] = array_merge($candOut, [
                'reference_id' => $meta['reference_id'] ?? null,
                'template_id'  => $meta['template_id'] ?? '-',
            ]);
        }

        $matchedRefPayload = null;
        if ($status === 'confident' && !empty($matchedKey)) {
            $matchedRefPayload = ActiveReferenceService::buildFullSetPayloadForSetKey((string) $matchedKey, $uid);
        }

        Log::info('[CHECK] detect-reference', [
            'user_id'         => $uid,
            'pool_count'      => count($candidates),
            'status'          => $status,
            'matched_set_key' => $matchedKey,
            'confidence'      => $matchData['confidence'] ?? null,
            'margin'          => $matchData['margin'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'data'    => [
                'status'            => $status,
                'matched_set_key'   => $matchedKey,
                'confidence'        => (float) ($matchData['confidence'] ?? 0.0),
                'margin'            => (float) ($matchData['margin'] ?? 0.0),
                'min_score'         => (float) ($matchData['min_score'] ?? 0.70),
                'min_margin'        => (float) ($matchData['min_margin'] ?? 0.05),
                'pool_count'        => count($candidates),
                'elapsed_ms'        => $matchData['elapsed_ms'] ?? null,
                'matched_reference' => $matchedRefPayload,
                'candidates'        => $enrichedCandidates,
            ],
        ], 200);
    }
}
