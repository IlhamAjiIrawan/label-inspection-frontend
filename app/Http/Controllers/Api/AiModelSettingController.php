<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AiModelSettingController extends Controller
{
    /**
     * Ambil model OCR & Similarity yang sedang aktif serta status ketersediaan library.
     *
     * GET /api/settings/ai-models
     */
    public function index(Request $request)
    {
        $fastApiBase = config('services.test_signal.base_url', 'http://127.0.0.1:9000/api/test/status');
        $parsed = parse_url($fastApiBase);
        $scheme = $parsed['scheme'] ?? 'http';
        $host = $parsed['host'] ?? '127.0.0.1';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $endpoint = "{$scheme}://{$host}{$port}/api/settings/models";

        $client = new Client([
            'timeout'         => 8,
            'connect_timeout' => 3,
            'http_errors'     => false,
        ]);

        try {
            $response = $client->get($endpoint, [
                'headers' => [
                    'Accept'    => 'application/json',
                    'X-API-Key' => config('services.test_signal.api_key', 'label-inspection-2026-key'),
                ],
            ]);

            $status = $response->getStatusCode();
            $bodyRaw = $response->getBody()->getContents();
            $body = json_decode($bodyRaw, true);

            if ($status >= 200 && $status < 300 && !empty($body['success'])) {
                return response()->json($body, 200);
            }

            // Jika response bukan JSON valid dari FastAPI (misal proxy blocking port), gunakan fallback
            if (!is_array($body)) {
                return response()->json($this->getOfflineFallbackData(), 200);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil konfigurasi model dari backend AI',
                'error'   => $body['message'] ?? 'fastapi_error',
            ], $status ?: 502);

        } catch (ConnectException $e) {
            Log::warning('[AI Model Setting] Gagal terhubung ke FastAPI /api/settings/models: ' . $e->getMessage());
            return response()->json($this->getOfflineFallbackData(), 200);
        } catch (\Exception $e) {
            return response()->json($this->getOfflineFallbackData(), 200);
        }
    }

    /**
     * Data fallback jika service backend AI FastAPI sedang belum dijalankan.
     */
    private function getOfflineFallbackData(): array
    {
        return [
            'success' => true,
            'offline' => true,
            'data'    => [
                'active_config' => [
                    'ocr_profile'          => 'rapidocr_multiscript',
                    'ocr_engine'           => 'paddle',
                    'rapidocr_rec_model'   => 'multiscript',
                    'ocr_cascade_enabled'  => false,
                    'compare_profile'      => 'rapidfuzz',
                    'compare_engine'       => 'rapidfuzz',
                    'updated_at'           => null,
                    'updated_by'           => 'fallback_offline',
                ],
                'ocr_profiles' => [
                    [
                        'profile'            => 'rapidocr_multiscript',
                        'name'               => 'RapidOCR Multi-Aksara Cepat (PP-OCRv5)',
                        'description'        => '1x Deteksi + Smart Script Router PP-OCRv5 ONNX (Latin diakritik, Yunani EL, Sirilik RU/BG/UK/KK, Arab AR).',
                        'engine'             => 'paddle',
                        'speed'              => 'Cepat (~2-4 detik / label)',
                        'recommended'        => true,
                        'is_active'          => true,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                    [
                        'profile'            => 'rapidocr_cascade',
                        'name'               => 'RapidOCR Hybrid Cascade',
                        'description'        => 'Model small dengan auto-eskalasi ke medium jika confidence < 0.88.',
                        'engine'             => 'paddle',
                        'speed'              => 'Cepat (~4-6 detik)',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                    [
                        'profile'            => 'rapidocr_small',
                        'name'               => 'RapidOCR Fast (Small)',
                        'description'        => 'Model small murni tanpa cascade. Paling ringan untuk CPU standar.',
                        'engine'             => 'paddle',
                        'speed'              => 'Sangat Cepat (~3-4 detik)',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                    [
                        'profile'            => 'rapidocr_medium',
                        'name'               => 'RapidOCR High-Accuracy (Medium)',
                        'description'        => 'Model medium pada semua baris. Akurasi maksimal.',
                        'engine'             => 'paddle',
                        'speed'              => 'Sedang (~12-16 detik)',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                    [
                        'profile'            => 'surya',
                        'name'               => 'Surya OCR (Multilingual Transformer)',
                        'description'        => 'SegFormer + Transformer offline untuk multi-aksara ekspor (Latin, Yunani EL, Sirilik RU/BG/KK, Arab AR).',
                        'engine'             => 'surya',
                        'speed'              => 'Lambat di CPU (~20-50 detik / crop)',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => false,
                        'unavailable_reason' => 'Service backend offline',
                    ],
                    [
                        'profile'            => 'vitstr',
                        'name'               => 'ViTSTR-Tiny (Vision Transformer)',
                        'description'        => 'Vision Transformer ultra-cepat untuk teks crop kata tunggal.',
                        'engine'             => 'vitstr',
                        'speed'              => 'Ultra Cepat (~1-2 detik)',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => false,
                        'unavailable_reason' => 'Service backend offline',
                    ],
                    [
                        'profile'            => 'tesseract',
                        'name'               => 'Tesseract OCR (2-Pass CLAHE)',
                        'description'        => 'Engine Tesseract klasik sebagai fallback.',
                        'engine'             => 'tesseract',
                        'speed'              => 'Sedang (~8-15 detik)',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                ],
                'compare_profiles' => [
                    [
                        'profile'            => 'rapidfuzz',
                        'name'               => 'RapidFuzz C++ (Levenshtein + Token Sort)',
                        'description'        => 'Pencocokan deterministik ultra cepat (<5ms), offline.',
                        'engine'             => 'rapidfuzz',
                        'recommended'        => true,
                        'is_active'          => true,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                    [
                        'profile'            => 'difflib',
                        'name'               => 'Python Difflib (SequenceMatcher)',
                        'description'        => 'Pencocokan urutan karakter standar library Python.',
                        'engine'             => 'difflib',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => true,
                        'unavailable_reason' => null,
                    ],
                    [
                        'profile'            => 'gemini_flash',
                        'name'               => 'Gemini Flash AI (Visual & Semantic Diff)',
                        'description'        => 'Audit visual & semantik berbasis multimodal cloud.',
                        'engine'             => 'gemini_flash',
                        'recommended'        => false,
                        'is_active'          => false,
                        'is_installed'       => false,
                        'unavailable_reason' => 'Service backend offline',
                    ],
                ],
            ],
        ];
    }

    /**
     * Perbarui model OCR & Similarity aktif saat runtime.
     *
     * POST /api/settings/ai-models
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'ocr_profile'     => 'nullable|string|in:rapidocr_multiscript,rapidocr_cascade,rapidocr_small,rapidocr_medium,surya,vitstr,tesseract',
            'compare_profile' => 'nullable|string|in:rapidfuzz,difflib,gemini_flash',
        ]);

        if (empty($validated['ocr_profile']) && empty($validated['compare_profile'])) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal satu konfigurasi (ocr_profile atau compare_profile).',
            ], 422);
        }

        $user = $request->user();
        $updatedBy = $user ? "{$user->name} ({$user->nik})" : "operator";

        $fastApiBase = config('services.test_signal.base_url', 'http://127.0.0.1:9000/api/test/status');
        $parsed = parse_url($fastApiBase);
        $scheme = $parsed['scheme'] ?? 'http';
        $host = $parsed['host'] ?? '127.0.0.1';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $endpoint = "{$scheme}://{$host}{$port}/api/settings/models";

        $payload = array_merge($validated, [
            'updated_by' => $updatedBy,
        ]);

        $client = new Client([
            'timeout'         => 8,
            'connect_timeout' => 3,
            'http_errors'     => false,
        ]);

        try {
            $response = $client->post($endpoint, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'X-API-Key'    => config('services.test_signal.api_key', 'label-inspection-2026-key'),
                ],
                'json' => $payload,
            ]);

            $status = $response->getStatusCode();
            $body = json_decode($response->getBody()->getContents(), true);

            if ($status >= 200 && $status < 300 && !empty($body['success'])) {
                Log::info('[AI Model Setting] Konfigurasi model AI berhasil diubah', [
                    'by'      => $updatedBy,
                    'payload' => $payload,
                    'result'  => $body['data'] ?? [],
                ]);

                return response()->json([
                    'success' => true,
                    'message' => $body['message'] ?? 'Konfigurasi model AI berhasil diperbarui.',
                    'data'    => $body['data'] ?? [],
                ], 200);
            }

            return response()->json([
                'success' => false,
                'message' => $body['message'] ?? 'Gagal memperbarui konfigurasi di backend AI',
                'error'   => $body['error'] ?? 'fastapi_rejected',
            ], $status ?: 422);

        } catch (ConnectException $e) {
            Log::error('[AI Model Setting] Koneksi ke FastAPI gagal: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal terhubung ke Backend AI FastAPI (Port 9000). Pastikan server FastAPI sedang berjalan.',
            ], 502);
        } catch (\Exception $e) {
            Log::error('[AI Model Setting] Exception: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage(),
            ], 500);
        }
    }
}
