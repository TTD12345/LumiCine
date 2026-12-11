<?php

class GeminiClient
{
    private string $apiKey;
    private string $model;
    private int $timeoutSeconds;

    public function __construct()
    {
        $this->apiKey = (string) (
            defined('GEMINI_API_KEY') ? GEMINI_API_KEY : (getenv('GEMINI_API_KEY') ?: '')
        );
        $configuredModel = (string) (
            defined('GEMINI_MODEL') ? GEMINI_MODEL : (getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash-lite')
        );
        $this->model = $configuredModel !== '' ? $configuredModel : 'gemini-3.5-flash-lite';
        $configuredTimeout = (string) (
            defined('GEMINI_TIMEOUT_SECONDS')
                ? GEMINI_TIMEOUT_SECONDS
                : (getenv('GEMINI_TIMEOUT_SECONDS') ?: '30')
        );
        $timeout = filter_var($configuredTimeout, FILTER_VALIDATE_INT);
        $this->timeoutSeconds = $timeout !== false && $timeout >= 5 && $timeout <= 120
            ? $timeout
            : 30;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function generateText(string $prompt, float $temperature = 0.2, int $maxOutputTokens = 512): array
    {
        if ($this->apiKey === '') {
            return [
                'ok' => false,
                'status' => 'CONFIGURATION_ERROR',
                'error' => 'GEMINI_API_KEY chưa được cấu hình.',
            ];
        }
        if (!function_exists('curl_init')) {
            return [
                'ok' => false,
                'status' => 'CONFIGURATION_ERROR',
                'error' => 'PHP cURL chưa được bật.',
            ];
        }
        if (lumicineUtf8Length($prompt) < 1 || lumicineUtf8Length($prompt) > 12000) {
            return [
                'ok' => false,
                'status' => 'INVALID_INPUT',
                'error' => 'Nội dung yêu cầu AI không hợp lệ.',
            ];
        }

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($this->model),
            rawurlencode($this->apiKey)
        );
        $payload = json_encode([
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'temperature' => max(0, min(1, $temperature)),
                'maxOutputTokens' => max(32, min(2048, $maxOutputTokens)),
            ],
        ], JSON_UNESCAPED_UNICODE);
        if (!is_string($payload)) {
            return [
                'ok' => false,
                'status' => 'CONFIGURATION_ERROR',
                'error' => 'Không thể tạo nội dung yêu cầu Gemini.',
            ];
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($curl);
        $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            return [
                'ok' => false,
                'status' => 'CONNECTION_ERROR',
                'error' => 'Không thể kết nối Gemini: ' . $curlError,
            ];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'status' => 'INVALID_RESPONSE',
                'error' => 'Gemini trả về phản hồi không hợp lệ.',
            ];
        }
        if ($httpStatus < 200 || $httpStatus >= 300) {
            $apiMessage = $decoded['error']['message'] ?? 'Gemini API đã từ chối yêu cầu.';
            return [
                'ok' => false,
                'status' => 'API_ERROR',
                'error' => substr((string) $apiMessage, 0, 500),
            ];
        }

        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return [
                'ok' => false,
                'status' => 'EMPTY_RESPONSE',
                'error' => 'Gemini không trả về nội dung.',
            ];
        }

        return [
            'ok' => true,
            'status' => 'ACTIVE',
            'text' => substr(trim($text), 0, 4000),
        ];
    }

    public function probe(): array
    {
        $result = $this->generateText(
            'Trả lời chính xác chuỗi: LUMICINE_GEMINI_ACTIVE',
            0,
            32
        );
        if ($result['ok']) {
            $result['status'] = 'ACTIVE';
            $result['model'] = $this->model;
        }
        return $result;
    }
}
