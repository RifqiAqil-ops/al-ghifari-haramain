<?php

namespace App\Services\Intelligence;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;

class ConversationMemoryService
{
    /**
     * Get recent conversation window for context-aware replies.
     */
    public function getHistoryWindow(AiConversation $conversation, int $limit = 8): array
    {
        return $conversation->messages()
            ->latest('id')
            ->take($limit)
            ->get()
            ->reverse()
            ->map(fn (AiMessage $m) => [
                'role' => $m->role,
                'content' => $m->content,
                'mode' => $m->mode,
                'intent' => $m->intent,
            ])
            ->values()
            ->toArray();
    }

    /**
     * Update conversation metadata (mode, last_intent, last_topic, summary) after a turn.
     */
    public function updateMemory(
        AiConversation $conversation,
        string $mode,
        string $intent,
        string $topic,
        string $lastPrompt
    ): void {
        $summarySnippet = mb_substr($lastPrompt, 0, 140);
        $summary = "Mode terakhir: {$mode} | Topik: {$topic} | Pertanyaan terakhir: {$summarySnippet}";

        $conversation->update([
            'last_intent' => $intent,
            'last_topic' => $topic,
            'context_summary' => $summary,
            'last_activity_at' => now(),
        ]);
    }

    /**
     * Clear all messages in a conversation owned by user while preserving the conversation shell.
     */
    public function clearConversation(AiConversation $conversation, User $user): void
    {
        if ($conversation->user_id !== $user->id) {
            abort(403, 'Anda tidak memiliki akses ke percakapan ini.');
        }

        $conversation->messages()->delete();
        $conversation->update([
            'last_intent' => null,
            'last_topic' => null,
            'context_summary' => null,
        ]);
    }
}
