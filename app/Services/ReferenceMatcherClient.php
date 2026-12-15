<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * Client HTTP untuk memanggil FastAPI POST /api/check/match-reference
 * (Auto-deteksi kategori Reference dari Pool Aktif berdasarkan teks split-preview).
 */
class ReferenceMatcherClient
{
    protected $matchUrl;
    protected $timeout;
    protected $apiKey;
    protected $client;

    public function __construct()
    {
        $defaultUrl = str_replace('/ocr/process', '/match-reference', (string) config('services.check_ocr.ocr_url', 'http://127.0.0.1:9000/api/check/process'));
        if ($defaultUrl === '' || strpos($defaultUrl, 'match-reference') === false) {
            $defaultUrl = 'http://127.0.0.1:9000/api/check/match-reference';
        }
        $this->matchUrl = config('services.check_ocr.match_url', $defaultUrl);
        $this->timeout = max(2, (int) config('services.check_ocr.match_timeout', 5));
        $this->apiKey = config('services.check_ocr.api_key')
            ?? config('services.check_external.api_key')
            ?? config('services.ocr.callback_api_key', '');
        $this->client = new Client([
            'timeout'         => $this->timeout,
            'connect_timeout' => 3,
            'http_errors'     => false,
        ]);
    }

    /**
     * Cocokkan teks & ikon hasil scan terhadap daftar kandidat Pool Aktif.
     *
     * @return array{success: bool, data?: array, error?: string, http_code?: int}
     */
    public function matchReference(array $slotTexts, array $candidates, ?array $slotIcons = null): array
    {
        $headers = [
            'Accept'       => 'application/json',
            'Content-Type' => 'application/json',
        ];
        if (!empty($this->apiKey)) {
            $headers['X-API-Key'] = $this->apiKey;
        }

        $payload = [
            'slot_texts' => $slotTexts,
            'slot_icons' => $slotIcons,
            'candidates' => $candidates,
        ];

        try {
            $res = $this->client->post($this->matchUrl, [
                'headers' => $headers,
                'json'    => $payload,
            ]);
            $code = $res->getStatusCode();
            $body = json_decode($res->getBody()->getContents(), true);

            if ($code >= 200 && $code < 300 && is_array($body) && !empty($body['success'])) {
                return ['success' => true, 'data' => $body, 'http_code' => $code];
            }

            $msg = is_array($body) ? ($body['message'] ?? $body['detail'] ?? "HTTP {$code}") : "HTTP {$code}";
            Log::warning('[DETECT REF] FastAPI non-2xx', ['http_code' => $code, 'error' => $msg]);
            return ['success' => false, 'error' => $msg, 'http_code' => $code];
        } catch (ConnectException $e) {
            Log::warning('[DETECT REF] FastAPI unreachable', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => 'FastAPI tidak dapat dihubungi: ' . $e->getMessage()];
        } catch (RequestException $e) {
            Log::warning('[DETECT REF] FastAPI request error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        } catch (\Exception $e) {
            Log::warning('[DETECT REF] unexpected error', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
