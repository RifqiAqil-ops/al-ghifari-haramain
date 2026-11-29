<?php

namespace App\Http\Controllers\Intelligence;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUserPreference;
use App\Services\Intelligence\AiManager;
use App\Services\Intelligence\ConversationMemoryService;
use App\Services\Intelligence\ExecutiveBriefingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AiAssistantController extends Controller
{
    public function __construct(
        protected AiManager $aiManager,
        protected ConversationMemoryService $memoryService,
        protected ExecutiveBriefingService $briefingService
    ) {
    }

    public function index(Request $request): View
    {
        $user = Auth::user();
        $conversations = AiConversation::where('user_id', $user->id)
            ->orderByDesc('last_activity_at')
            ->latest()
            ->get();

        $activeConversation = null;
        if ($request->has('c')) {
            $activeConversation = AiConversation::with('messages')
                ->where('user_id', $user->id)
                ->where('id', $request->input('c'))
                ->first();
        }

        if (!$activeConversation && $conversations->isNotEmpty()) {
            $activeConversation = $conversations->first()->load('messages');
        }

        $activeProvider = $this->aiManager->getProvider()->getProviderName();
        $preference = AiUserPreference::firstOrCreate(
            ['user_id' => $user->id],
            [
                'preferred_language' => 'id',
                'conversation_tone' => 'balanced',
                'response_length' => 'balanced',
                'default_mode' => 'auto',
            ]
        );

        $dailyBriefing = $this->briefingService->getDailyBriefing();

        return view('intelligence.assistant', compact(
            'conversations',
            'activeConversation',
            'activeProvider',
            'preference',
            'dailyBriefing'
        ));
    }

    public function newConversation(Request $request): JsonResponse
    {
        $user = Auth::user();
        $mode = in_array($request->input('mode'), ['auto', 'business', 'personal'], true)
            ? $request->input('mode')
            : 'auto';

        $conversation = AiConversation::create([
            'user_id' => $user->id,
            'title' => 'Percakapan ' . now()->translatedFormat('d M H:i'),
            'mode' => $mode,
            'last_activity_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'conversation_id' => $conversation->id,
            'redirect' => route('intelligence.assistant.index', ['c' => $conversation->id]),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string|max:1500',
            'conversation_id' => 'nullable|exists:ai_conversations,id',
            'mode' => 'nullable|in:auto,business,personal',
        ]);

        $user = Auth::user();
        $prompt = trim($request->input('message'));
        $preference = AiUserPreference::where('user_id', $user->id)->first();
        $requestedMode = $request->input('mode') ?? ($preference?->default_mode ?? 'auto');

        if ($request->filled('conversation_id')) {
            $conversation = AiConversation::where('id', $request->conversation_id)
                ->where('user_id', $user->id)
                ->firstOrFail();
        } else {
            $conversation = AiConversation::create([
                'user_id' => $user->id,
                'title' => mb_substr($prompt, 0, 45) . (mb_strlen($prompt) > 45 ? '...' : ''),
                'mode' => $requestedMode,
                'last_activity_at' => now(),
            ]);
        }

        // Get history window before storing new user message
        $history = $this->memoryService->getHistoryWindow($conversation, 8);

        $userMsg = AiMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $prompt,
            'provider' => $this->aiManager->getProvider()->getProviderName(),
            'mode' => $requestedMode,
        ]);

        // Role-aware & memory-aware context
        $context = [
            'user' => $user,
            'user_role' => $user->roles->pluck('name')->first() ?? 'Staff',
            'user_name' => $user->name,
            'has_financial_access' => $user->can('intelligence.financial'),
            'mode' => $requestedMode,
            'last_topic' => $conversation->last_topic,
            'context_summary' => $conversation->context_summary,
        ];

        $replyData = $this->aiManager->chat($prompt, $context, $history);

        $userMsg->update([
            'mode' => $replyData['mode'] ?? $requestedMode,
            'intent' => $replyData['intent'] ?? null,
        ]);

        $botMessage = AiMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $replyData['content'],
            'grounding_data' => $replyData['grounding'] ?? null,
            'tokens_used' => $replyData['tokens_used'] ?? 0,
            'provider' => $replyData['provider'] ?? 'local_heuristic',
            'mode' => $replyData['mode'] ?? 'business',
            'intent' => $replyData['intent'] ?? null,
        ]);

        $this->memoryService->updateMemory(
            $conversation,
            $replyData['mode'] ?? 'business',
            $replyData['intent'] ?? 'general',
            $replyData['topic'] ?? 'general',
            $prompt
        );

        return response()->json([
            'success' => true,
            'conversation_id' => $conversation->id,
            'message_id' => $botMessage->id,
            'reply' => $botMessage->content,
            'grounding' => $botMessage->grounding_data,
            'provider' => $botMessage->provider,
            'mode' => $botMessage->mode,
            'intent' => $botMessage->intent,
        ]);
    }

    public function feedback(Request $request, AiMessage $message): JsonResponse
    {
        $request->validate([
            'feedback' => 'required|in:helpful,unhelpful',
        ]);

        $user = Auth::user();
        if ($message->conversation?->user_id !== $user->id) {
            abort(403);
        }

        $message->update(['feedback' => $request->feedback]);

        return response()->json(['success' => true, 'feedback' => $message->feedback]);
    }

    public function clearConversation(AiConversation $conversation): RedirectResponse
    {
        $this->memoryService->clearConversation($conversation, Auth::user());

        return redirect()->route('intelligence.assistant.index', ['c' => $conversation->id])
            ->with('toast_info', 'Riwayat pesan pada percakapan ini telah dibersihkan.');
    }

    public function savePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'preferred_language' => 'required|in:id,en',
            'conversation_tone' => 'required|in:balanced,formal,casual',
            'response_length' => 'required|in:concise,balanced,detailed',
            'default_mode' => 'required|in:auto,business,personal',
            'custom_instructions' => 'nullable|string|max:300',
        ]);

        AiUserPreference::updateOrCreate(
            ['user_id' => Auth::id()],
            $validated
        );

        return redirect()->back()->with('toast_success', 'Preferensi AI Companion berhasil disimpan.');
    }
}
