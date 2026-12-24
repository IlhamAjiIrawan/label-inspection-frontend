<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AiModelSettingController;
use App\Http\Controllers\Api\CheckCaptureController;
use App\Http\Controllers\Api\CheckSplitOcrController;
use App\Http\Controllers\Api\CheckCompareCallbackController;
use App\Http\Controllers\Api\CheckImageCleanupController;
use App\Http\Controllers\Api\CheckOcrCallbackController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\LabelCaptureController;
use App\Http\Controllers\Api\ManualReferenceController;
use App\Http\Controllers\Api\OcrCallbackController;
use App\Http\Controllers\Api\OcrTextEditController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\TestSignalController;
use App\Http\Controllers\Api\UserManagementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware(['throttle:login'])->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->middleware('throttle:60,1');
    Route::get('/user', function (Request $request) {
        $user = $request->user();
        if (!$user->is_active) {
            $user->tokens()->delete();
            return response()->json([
                'message' => 'Akun Anda sedang dinonaktifkan. Hubungi Supervisor/Admin QC.',
                'error'   => 'account_inactive'
            ], 403);
        }
        return response()->json([
            'id'        => $user->id,
            'name'      => $user->name,
            'username'  => $user->username,
            'nik'       => $user->nik,
            'role'      => $user->role ?? 'operator',
            'is_active' => (bool) $user->is_active,
        ]);
    });

    Route::get('/references', [ReferenceController::class, 'index'])->middleware('throttle:references-read');
    Route::get('/references/latest', [ReferenceController::class, 'latest'])->middleware('throttle:references-read');
    Route::get('/references/active-pool', [ReferenceController::class, 'activePool'])->middleware('throttle:references-read');
    Route::post('/references/active-pool', [ReferenceController::class, 'updateActivePool'])->middleware('throttle:references-write');
    Route::get('/references/session/{session_key}', [ReferenceController::class, 'session'])->middleware('throttle:references-read');
    Route::delete('/references/session/{session_key}', [ReferenceController::class, 'destroySession'])->middleware('throttle:references-write');
    // Library Global FastAPI — WAJIB sebelum /references/{reference} agar tidak tertangkap sebagai {reference}=library
    Route::get('/references-library', [ReferenceController::class, 'library'])->middleware('throttle:references-read');
    Route::get('/references-library/health', [ReferenceController::class, 'libraryHealth'])->middleware('throttle:references-read');
    Route::post('/references/import', [ReferenceController::class, 'importFromLibrary'])->middleware('throttle:references-write');
    Route::post('/references/detect-regions', [ReferenceController::class, 'detectRegions'])->middleware('throttle:detect-regions');
    Route::post('/references/batch', [ReferenceController::class, 'storeBatch'])->middleware('throttle:references-write');
    Route::post('/references/activate', [ReferenceController::class, 'activate'])->middleware('throttle:references-write');
    Route::delete('/references-library/{ref_id}', [ReferenceController::class, 'destroyLibrary'])->middleware('throttle:references-write');
    Route::get('/references/{reference}/image', [ReferenceController::class, 'image'])->middleware('throttle:reference-image');
    Route::get('/references/{reference}', [ReferenceController::class, 'show'])->middleware('throttle:references-read');
    Route::patch('/references/{reference}/ocr-text', [OcrTextEditController::class, 'updateReferenceOcrText'])->middleware('throttle:references-write');
    Route::post('/references/{reference}/ocr-text/revert', [OcrTextEditController::class, 'revertReferenceOcrText'])->middleware('throttle:references-write');
    Route::patch('/references/{reference}', [ReferenceController::class, 'update'])->middleware('throttle:references-write');
    Route::delete('/references/{reference}', [ReferenceController::class, 'destroy'])->middleware('throttle:references-write');
    Route::post('/references', [ReferenceController::class, 'store'])->middleware('throttle:references-write');

    // Reference Manual (Ground Truth Uji Model — terbuka untuk Admin & Operator)
    Route::get('/manual-references', [ManualReferenceController::class, 'index'])->middleware('throttle:references-read');
    Route::get('/manual-references/{manualReference}', [ManualReferenceController::class, 'show'])->middleware('throttle:references-read');
    Route::post('/manual-references', [ManualReferenceController::class, 'store'])->middleware('throttle:references-write');
    Route::match(['put', 'patch'], '/manual-references/{manualReference}', [ManualReferenceController::class, 'update'])->middleware('throttle:references-write');
    Route::delete('/manual-references/{manualReference}', [ManualReferenceController::class, 'destroy'])->middleware('throttle:references-write');

    // Auto OCR preview — dipanggil otomatis setelah Capture (tanpa simpan DB)
    Route::post('/ocr/preview', [TestSignalController::class, 'preview'])
        ->middleware('throttle:ocr-preview');
    Route::post('/ocr/suggest-corrections', [OcrTextEditController::class, 'suggestCorrections'])
        ->middleware('throttle:ocr-preview');

    // CP-016: Retake cleanup — hapus pending OCR + file untuk filename lama (single flight, anti stale)
    Route::post('/ocr/retake-cleanup', [TestSignalController::class, 'retakeCleanup'])
        ->middleware('throttle:15,1');

    // Checking split OCR per Label (Label 1 & Label 2 per sisi) — single flow FastAPI.
    // Opsi C (Snap & Auto-Detect OpenCV): deteksi & pelurusan wilayah label
    Route::post('/check/detect-regions', [ReferenceController::class, 'detectRegions'])
        ->middleware('throttle:detect-regions');
    Route::post('/check/detect-reference', [CheckCaptureController::class, 'detectReference'])
        ->middleware('throttle:split-preview');
    // FIX 429 (2026-10-08): named limiter per-route agar polling status
    // tidak memakan kuota preview. Definisi di RouteServiceProvider.
    Route::post('/check/split-preview', [CheckSplitOcrController::class, 'preview'])
        ->middleware('throttle:split-preview');
    Route::get('/check/split-ocr-status', [CheckSplitOcrController::class, 'status'])
        ->middleware('throttle:split-status');
    Route::post('/check/split-retake-cleanup', [CheckSplitOcrController::class, 'retakeCleanup'])
        ->middleware('throttle:15,1');
    Route::post('/ocr/cleanup-stale', [TestSignalController::class, 'cleanupStale'])
        ->middleware('throttle:5,1');

    Route::post('/test', [TestSignalController::class, 'send']);
    // Fallback PULL — cek OCR via DB atau external (hybrid webhook fallback)
    Route::get('/test/ocr-status', [TestSignalController::class, 'ocrStatus'])
        ->middleware('throttle:ocr-status');
    Route::get('/ocr/{filename}', [TestSignalController::class, 'show'])
        ->middleware('throttle:ocr-status');

    Route::get('/captures', [LabelCaptureController::class, 'index']);
    Route::post('/captures/fetch', [LabelCaptureController::class, 'fetch']);
    Route::post('/captures/{capture}/retry', [LabelCaptureController::class, 'retry']);

    // Check batch upload — 5 label sekaligus ke DB (siap FastAPI OCR)
    Route::post('/check/captures', [CheckCaptureController::class, 'storeBatch'])->middleware('throttle:30,1');
    Route::get('/check/sessions', [CheckCaptureController::class, 'index'])->middleware('throttle:30,1');
    Route::get('/check/captures/{capture}/image', [CheckCaptureController::class, 'image'])->middleware('throttle:reference-image');
    Route::patch('/check/captures/{capture}/text', [OcrTextEditController::class, 'updateCheckCaptureText'])->middleware('throttle:check-process');
    Route::post('/check/captures/{capture}/text/revert', [OcrTextEditController::class, 'revertCheckCaptureText'])->middleware('throttle:check-process');
    Route::post('/check/captures/{capture}/recompare-preview', [OcrTextEditController::class, 'recomparePreview'])->middleware('throttle:check-process');
    Route::get('/ocr-text-edits', [OcrTextEditController::class, 'indexEditLogs'])->middleware('throttle:references-read');
    Route::get('/check/sessions/{session}', [CheckCaptureController::class, 'show'])->middleware('throttle:sessions-show');
    Route::get('/check/sets/{set_code}', [CheckCaptureController::class, 'showSet'])->middleware('throttle:sessions-show');
    Route::post('/check/sessions/{session}/retry-external', [CheckCaptureController::class, 'retryExternal'])->middleware('throttle:10,1');
    // Process 5 labels → FastAPI OCR → callback 5× console log (CP-034)
    Route::post('/check/sessions/{session}/process', [CheckCaptureController::class, 'process'])->middleware('throttle:check-process');
    // Compare similarity Front-vs-Front & Back-vs-Back (4 pairs) — Phase 1 stub (auth:sanctum)
    Route::post('/check/sessions/{session}/compare-similarity', [CheckCaptureController::class, 'compareSimilarity'])->middleware('throttle:10,1');
    // Visual Compare Mode — hasil compare per batch untuk polling browser/web (sementara)
    Route::get('/check/sessions/{session}/compare-result', [CheckCompareCallbackController::class, 'show'])->middleware('throttle:compare-result');

    // Pengaturan Multi-Model OCR & Similarity Dinamis (Dashboard)
    Route::get('/settings/ai-models', [AiModelSettingController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/settings/ai-models', [AiModelSettingController::class, 'update'])->middleware('throttle:20,1');

    // Manajemen User — Hanya Role Admin QC
    Route::middleware('admin')->group(function () {
        Route::get('/users', [UserManagementController::class, 'index'])->middleware('throttle:30,1');
        Route::post('/users', [UserManagementController::class, 'store'])->middleware('throttle:15,1');
        Route::match(['put', 'patch'], '/users/{id}', [UserManagementController::class, 'update'])->middleware('throttle:15,1');
        Route::patch('/users/{id}/toggle-active', [UserManagementController::class, 'toggleActive'])->middleware('throttle:20,1');
        Route::delete('/users/{id}', [UserManagementController::class, 'destroy'])->middleware('throttle:10,1');

        // Storage & Retensi Pembersihan Image Check — Hanya Role Admin QC
        Route::get('/admin/check-images/stats', [CheckImageCleanupController::class, 'stats'])->middleware('throttle:30,1');
        Route::post('/admin/check-images/cleanup', [CheckImageCleanupController::class, 'cleanup'])->middleware('throttle:10,1');
    });
});

// PUBLIC webhook — FastAPI PUSH (tidak pakai sanctum, verifikasi HMAC di controller)
Route::post('/ocr/callback', [OcrCallbackController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('ocr.callback');

// PUBLIC webhook — FastAPI Check OCR per label PUSH (5 POST per batch, retain 1 batch)
// Tidak pakai sanctum, verifikasi X-API-Key + HMAC di controller. Console log dulu, DB opsional fase 2.
Route::post('/check/ocr/callback', [CheckOcrCallbackController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('check.ocr.callback');

// PUBLIC webhook — FastAPI Visual Compare PUSH (1 POST per batch)
// Tidak pakai sanctum, verifikasi X-API-Key + HMAC di controller.
// Console log (pail --filter=COMPARE) + persist DB + cache untuk polling web.
Route::post('/check/compare/callback', [CheckCompareCallbackController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('check.compare.callback');


