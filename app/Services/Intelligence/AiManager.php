<?php

namespace App\Services\Intelligence;

use App\Models\AiUserPreference;
use App\Models\User;
use App\Services\Intelligence\Contracts\AiProviderInterface;
use App\Services\Intelligence\Providers\GeminiProvider;
use App\Services\Intelligence\Providers\LocalHeuristicProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AiManager
{
    protected LocalHeuristicProvider $localProvider;
    protected GeminiProvider $geminiProvider;
    protected IntentDetectionService $intentDetector;
    protected BusinessContextEngine $contextEngine;
    protected PromptManagementService $promptManager;

    public function __construct(
        ?IntentDetectionService $intentDetector = null,
        ?BusinessContextEngine $contextEngine = null,
        ?PromptManagementService $promptManager = null
    ) {
        $this->localProvider = new LocalHeuristicProvider();
        $this->geminiProvider = new GeminiProvider();
        $this->intentDetector = $intentDetector ?? app(IntentDetectionService::class);
        $this->contextEngine = $contextEngine ?? app(BusinessContextEngine::class);
        $this->promptManager = $promptManager ?? app(PromptManagementService::class);
    }

    /**
     * Resolve the active AI provider.
     * Prefers Gemini if configured, otherwise falls back gracefully to Local Heuristic.
     */
    public function getProvider(): AiProviderInterface
    {
        if ($this->geminiProvider->isAvailable()) {
            return $this->geminiProvider;
        }

        return $this->localProvider;
    }

    /**
     * Send chat prompt with intent detection, role-aware context engine,
     * personal/business mode switching, and automatic transparent fallback.
     */
    public function chat(string $prompt, array $context = [], array $history = []): array
    {
        $requestedMode = $context['mode'] ?? 'auto';
        $lastTopic = $context['last_topic'] ?? null;
        $contextSummary = $context['context_summary'] ?? null;

        $detection = $this->intentDetector->detect($prompt, $requestedMode, $lastTopic);
        $mode = $detection['mode'];
        $intent = $detection['intent'];

        /** @var User|null $user */
        $user = $context['user'] ?? Auth::user();
        $preference = $user ? AiUserPreference::where('user_id', $user->id)->first() : null;

        // Only query company database when business context is actually needed
        $businessContext = [];
        if ($detection['needs_business_context'] && $user instanceof User) {
            $businessContext = $this->contextEngine->buildContext($user, $intent);
        }

        $systemInstruction = $this->promptManager->buildSystemInstruction($mode, $preference, $contextSummary);

        $enrichedContext = array_merge($context, $businessContext, [
            '_mode' => $mode,
            '_intent' => $intent,
            '_topic' => $detection['topic'],
            '_system_instruction' => $systemInstruction,
        ]);
        unset($enrichedContext['user']);

        $provider = $this->getProvider();

        try {
            $response = $provider->chat($prompt, $enrichedContext, $history);
        } catch (\Throwable $e) {
            Log::warning("AI Provider {$provider->getProviderName()} failed. Falling back to Local Heuristic: " . $e->getMessage());
            $response = $this->localProvider->chat($prompt, $enrichedContext, $history);
            $response['grounding']['fallback_from'] = $provider->getProviderName();
        }

        $response['mode'] = $mode;
        $response['intent'] = $intent;
        $response['topic'] = $detection['topic'];

        return $response;
    }
}
