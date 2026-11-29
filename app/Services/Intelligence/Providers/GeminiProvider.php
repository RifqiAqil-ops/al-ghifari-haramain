<?php

namespace App\Services\Intelligence\Providers;

use App\Services\Intelligence\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider implements AiProviderInterface
{
    protected ?string $apiKey;
    protected string $model;

    public function __construct()
    {
        $this->apiKey = config('services.gemini.api_key', env('GEMINI_API_KEY'));
        $this->model = config('services.gemini.model', env('GEMINI_MODEL', 'gemini-1.5-flash'));
    }

    public function isAvailable(): bool
    {
        return !empty($this->apiKey);
    }

    public function getProviderName(): string
    {
        return 'gemini';
    }

    public function chat(string $prompt, array $context = [], array $history = []): array
    {
        if (!$this->isAvailable()) {
            throw new \RuntimeException('Gemini API Key is not configured.');
        }

        $mode = $context['_mode'] ?? 'business';
        $systemInstruction = $context['_system_instruction'] ?? (
            "Anda adalah asisten AI eksekutif untuk Al Ghifari Haramain. " .
            "Berikan jawaban profesional, akurat, santun, dan berdasarkan data yang diberikan."
        );

        // Strip internal meta keys before sending context payload to LLM
        $cleanContext = array_filter(
            $context,
            fn ($key) => !str_starts_with((string) $key, '_'),
            ARRAY_FILTER_USE_KEY
        );

        $contents = [];
        foreach ($history as $msg) {
            $contents[] = [
                'role' => ($msg['role'] ?? 'user') === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) ($msg['content'] ?? '')]],
            ];
        }

        if ($mode === 'business' && !empty($cleanContext)) {
            $userPayload = "Konteks data bisnis terstruktur:\n" . json_encode($cleanContext, JSON_UNESCAPED_UNICODE)
                . "\n\nPertanyaan pengguna:\n" . $prompt;
        } else {
            $userPayload = $prompt;
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userPayload]],
        ];

        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key={$this->apiKey}";
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => $contents,
        ];

        $maxAttempts = 2; // 1 initial attempt + 1 limited retry on transient rate limit / 503
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = Http::timeout(20)->post($endpoint, $payload);

                if ($response->successful()) {
                    $data = $response->json();
                    $reply = $data['candidates'][0]['content']['parts'][0]['text'] ?? 'Maaf, respon AI kosong.';
                    $tokensUsed = (int) ($data['usageMetadata']['totalTokenCount'] ?? 150);

                    return [
                        'content' => $reply,
                        'tokens_used' => $tokensUsed,
                        'grounding' => [
                            'engine' => 'Google Gemini API (' . $this->model . ')',
                            'mode' => $mode,
                            'timestamp' => now()->toIso8601String(),
                            'modules' => $cleanContext['modules_included'] ?? [],
                            'is_generative' => true,
                        ],
                        'provider' => $this->getProviderName(),
                    ];
                }

                $status = $response->status();
                // Do NOT log API key or endpoint URL with key
                Log::warning("Gemini API returned HTTP {$status} on attempt {$attempt}.");

                if (in_array($status, [429, 503], true) && $attempt < $maxAttempts) {
                    usleep(300000); // 300ms backoff
                    continue;
                }

                throw new \RuntimeException("Gemini API responded with status: {$status}");
            } catch (\Throwable $e) {
                // Sanitize error message so API key is never logged
                $safeMessage = str_replace((string) $this->apiKey, '[REDACTED]', $e->getMessage());
                Log::error('Gemini Provider Exception: ' . $safeMessage);
                if ($attempt >= $maxAttempts) {
                    throw new \RuntimeException($safeMessage, 0, $e);
                }
            }
        }

        throw new \RuntimeException('Gemini Provider failed after retry.');
    }
}
