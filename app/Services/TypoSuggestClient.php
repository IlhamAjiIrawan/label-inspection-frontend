<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * Client HTTP untuk memanggil FastAPI POST /api/ocr/suggest-corrections
 * (Rekomendasi perbaikan typo per kata — advisory only).
 */
class TypoSuggestClient
{
    protected $suggestUrl;
    protected $timeout;
    protected $apiKey;
    protected $client;

    public function __construct()
    {
        $base = (string) config('services.test_signal.base_url', 'http://127.0.0.1:9000/api/test/status');
        $defaultUrl = preg_replace('#/api/.*$#', '/api/ocr/suggest-corrections', rtrim($base, '/'));
        if (!$defaultUrl || strpos($defaultUrl, 'suggest-corrections') === false) {
            $defaultUrl = 'http://127.0.0.1:9000/api/ocr/suggest-corrections';
        }

        $this->suggestUrl = config('services.ocr.suggest_url', $defaultUrl);
        $this->timeout = max(2, (int) config('services.ocr.suggest_timeout', 4));
        $this->apiKey = config('services.check_ocr.api_key')
            ?? config('services.ocr.callback_api_key', '');
        $this->client = new Client([
            'timeout'         => $this->timeout,
            'connect_timeout' => 2,
            'http_errors'     => false,
        ]);
    }

    /**
     * Minta saran perbaikan typo dari FastAPI. Selalu mengembalikan struktur aman saat offline.
     *
     * @return array{success: bool, unavailable?: bool, data: array, error?: string}
     */
    public function suggest(
        string $text,
        string $mode = 'reference',
        ?array $lineScores = null,
        ?array $scripts = null,
        ?array $extraVocab = null
    ): array {
        $headers = [
            'Accept'       => 'application/json',
            'Content-Type' => 'application/json',
        ];
        if (!empty($this->apiKey)) {
            $headers['X-API-Key'] = $this->apiKey;
        }

        $payload = [
            'text'        => $text,
            'mode'        => $mode,
            'line_scores' => $lineScores,
            'scripts'     => $scripts,
            // Prinsip 6: mode "check" tidak pernah mengirim vocab Reference.
            'extra_vocab' => ($mode === 'check') ? [] : ($extraVocab ?? []),
        ];

        try {
            $res = $this->client->post($this->suggestUrl, [
                'headers' => $headers,
                'json'    => $payload,
            ]);
            $code = $res->getStatusCode();
            $body = json_decode($res->getBody()->getContents(), true);

            if ($code >= 200 && $code < 300 && is_array($body) && !empty($body['success']) && is_array($body['data'] ?? null)) {
                return ['success' => true, 'data' => $body['data']];
            }

            $msg = is_array($body) ? ($body['message'] ?? $body['detail'] ?? "HTTP {$code}") : "HTTP {$code}";
            Log::warning('[TYPO-SUGGEST] FastAPI non-2xx', ['http_code' => $code, 'error' => $msg]);
            return [
                'success'     => false,
                'unavailable' => true,
                'error'       => $msg,
                'data'        => ['suggestions' => [], 'flags' => [], 'mode' => $mode],
            ];
        } catch (ConnectException $e) {
            Log::debug('[TYPO-SUGGEST] FastAPI unreachable', ['error' => $e->getMessage()]);
            return [
                'success'     => false,
                'unavailable' => true,
                'error'       => $e->getMessage(),
                'data'        => ['suggestions' => [], 'flags' => [], 'mode' => $mode],
            ];
        } catch (RequestException $e) {
            Log::warning('[TYPO-SUGGEST] HTTP exception', ['error' => $e->getMessage()]);
            return [
                'success'     => false,
                'unavailable' => true,
                'error'       => $e->getMessage(),
                'data'        => ['suggestions' => [], 'flags' => [], 'mode' => $mode],
            ];
        } catch (\Exception $e) {
            Log::warning('[TYPO-SUGGEST] exception', ['error' => $e->getMessage()]);
            return [
                'success'     => false,
                'unavailable' => true,
                'error'       => $e->getMessage(),
                'data'        => ['suggestions' => [], 'flags' => [], 'mode' => $mode],
            ];
        }
    }
}
