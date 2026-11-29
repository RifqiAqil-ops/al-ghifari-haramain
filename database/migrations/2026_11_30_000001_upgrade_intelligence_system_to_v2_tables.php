<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend ai_conversations for mode & context memory
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->string('mode', 20)->default('auto')->after('title'); // auto, business, personal
            $table->string('last_intent', 60)->nullable()->after('mode');
            $table->string('last_topic', 100)->nullable()->after('last_intent');
            $table->text('context_summary')->nullable()->after('last_topic');
            $table->timestamp('last_activity_at')->nullable()->after('context_summary');
        });

        // 2. Extend ai_messages for mode, intent, and user feedback
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->string('mode', 20)->nullable()->after('provider');
            $table->string('intent', 60)->nullable()->after('mode');
            $table->string('feedback', 20)->nullable()->after('intent'); // helpful, unhelpful
        });

        // 3. AI User Preferences for Personal Companion & Business Tone
        Schema::create('ai_user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('preferred_language', 10)->default('id'); // id, en
            $table->string('conversation_tone', 20)->default('balanced'); // balanced, formal, casual
            $table->string('response_length', 20)->default('balanced'); // concise, balanced, detailed
            $table->string('default_mode', 20)->default('auto'); // auto, business, personal
            $table->text('custom_instructions')->nullable();
            $table->timestamps();
        });

        // 4. Controlled Autonomous Execution Proposals (Human-in-the-Loop)
        Schema::create('ai_action_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action_type', 60); // invoice_reminder, hotel_followup, alert_resolution, report_draft
            $table->string('title');
            $table->text('description');
            $table->string('target_entity_type', 60)->nullable();
            $table->unsignedBigInteger('target_entity_id')->nullable();
            $table->json('payload')->nullable();
            $table->string('risk_level', 20)->default('medium'); // low, medium, high
            $table->string('status', 30)->default('pending_approval'); // pending_approval, approved, rejected, executed
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // 5. Widen smart_insights.category so hotel & fx alerts are supported cleanly
        Schema::table('smart_insights', function (Blueprint $table) {
            $table->string('category', 50)->default('operational')->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_action_proposals');
        Schema::dropIfExists('ai_user_preferences');

        Schema::table('ai_messages', function (Blueprint $table) {
            $table->dropColumn(['mode', 'intent', 'feedback']);
        });

        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropColumn(['mode', 'last_intent', 'last_topic', 'context_summary', 'last_activity_at']);
        });
    }
};
