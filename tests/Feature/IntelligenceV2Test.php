<?php

namespace Tests\Feature;

use App\Models\AiActionProposal;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUserPreference;
use App\Models\Hotel;
use App\Models\HotelCustomer;
use App\Models\HotelInvoice;
use App\Models\Jamaah;
use App\Models\SmartInsight;
use App\Models\User;
use App\Services\Hotel\Contracts\ExchangeRateProviderInterface;
use App\Services\Hotel\ExchangeRateService;
use App\Services\Intelligence\AiManager;
use App\Services\Intelligence\AlertCenterService;
use App\Services\Intelligence\BusinessContextEngine;
use App\Services\Intelligence\ControlledExecutionService;
use App\Services\Intelligence\ExecutiveBriefingService;
use App\Services\Intelligence\IntentDetectionService;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\IntelligenceRuleSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntelligenceV2Test extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $staffUser;
    protected User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(UserSeeder::class);
        $this->seed(CompanySettingSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(IntelligenceRuleSeeder::class);

        $this->superAdmin = User::where('email', 'superadmin@alghifari.com')->firstOrFail();
        $this->staffUser = User::where('email', 'staff@alghifari.com')->firstOrFail();
        $this->financeUser = User::where('email', 'finance@alghifari.com')->firstOrFail();

        // Bind deterministic mock FX provider so tests never require external network
        $this->app->bind(ExchangeRateProviderInterface::class, function () {
            return new class implements ExchangeRateProviderInterface {
                public function getProviderName(): string { return 'MockOpenAccess'; }
                public function isAvailable(): bool { return true; }
                public function getRate(string $baseCurrency = 'SAR', string $targetCurrency = 'IDR'): array {
                    return [
                        'rate' => 4850.0000,
                        'provider' => 'MockOpenAccess',
                        'timestamp' => now()->toIso8601String(),
                        'status' => 'daily_stable',
                        'is_fallback' => false,
                    ];
                }
            };
        });
        $this->app->bind(ExchangeRateService::class, function ($app) {
            return new ExchangeRateService($app->make(ExchangeRateProviderInterface::class));
        });
    }

    public function test_intent_detection_switches_between_personal_and_business_modes(): void
    {
        $detector = new IntentDetectionService();

        $casual = $detector->detect('Halo, lagi ngapain? Hari ini capek banget.', 'auto');
        $this->assertEquals('personal', $casual['mode']);
        $this->assertFalse($casual['needs_business_context']);

        $business = $detector->detect('Berapa omzet hotel bulan ini dalam SAR?', 'auto');
        $this->assertEquals('business', $business['mode']);
        $this->assertEquals('hotel_intelligence', $business['intent']);
        $this->assertTrue($business['needs_business_context']);

        // Follow-up inherits business topic automatically
        $followUp = $detector->detect('Bagaimana dibandingkan bulan lalu?', 'auto', $business['topic']);
        $this->assertEquals('business', $followUp['mode']);
        $this->assertEquals('hotel_intelligence', $followUp['intent']);
        $this->assertTrue($followUp['is_follow_up']);

        // Manual mode overrides auto detection
        $manualPersonal = $detector->detect('Berapa omzet hotel?', 'personal');
        $this->assertEquals('personal', $manualPersonal['mode']);
    }

    public function test_business_context_engine_respects_permissions_and_protects_pii(): void
    {
        $engine = app(BusinessContextEngine::class);

        // Super Admin gets full context without PII
        $adminContext = $engine->buildContext($this->superAdmin, 'business_general');
        $this->assertArrayHasKey('finance', $adminContext);
        $this->assertArrayHasKey('hotel', $adminContext);
        $this->assertArrayHasKey('haji_umrah', $adminContext);

        // Ensure no NIK or passport numbers leak into context
        $json = json_encode($adminContext);
        $jamaah = Jamaah::first();
        if ($jamaah && $jamaah->nik) {
            $this->assertStringNotContainsString($jamaah->nik, $json);
        }
        if ($jamaah && $jamaah->passport_number) {
            $this->assertStringNotContainsString($jamaah->passport_number, $json);
        }

        // Non-financial user should not receive finance metrics
        $nonFinanceUser = User::factory()->create();
        $nonFinanceContext = $engine->buildContext($nonFinanceUser, 'financial_reasoning');
        $this->assertArrayNotHasKey('finance', $nonFinanceContext);
    }

    public function test_gemini_provider_success_and_timeout_fallback_to_local_heuristic(): void
    {
        Config::set('services.gemini.api_key', 'fake-test-api-key-123');
        Config::set('services.gemini.model', 'gemini-1.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [
                        ['content' => ['parts' => [['text' => 'Ini adalah respon generatif dari Gemini.']]]],
                    ],
                    'usageMetadata' => ['totalTokenCount' => 88],
                ], 200)
                ->push(['error' => 'Service Unavailable'], 503)
                ->push(['error' => 'Service Unavailable'], 503),
        ]);

        $aiManager = app(AiManager::class);
        $reply = $aiManager->chat('Halo, apa kabar?', ['user' => $this->superAdmin, 'mode' => 'personal']);
        $this->assertEquals('gemini', $reply['provider']);
        $this->assertEquals('personal', $reply['mode']);
        $this->assertStringContainsString('Gemini', $reply['content']);

        // 2. Timeout / error fallback path (consumes the 2x 503 responses including retry)
        $fallbackReply = $aiManager->chat('Bagaimana kondisi keuangan perusahaan?', ['user' => $this->superAdmin, 'mode' => 'business']);
        $this->assertEquals('local_heuristic', $fallbackReply['provider']);
        $this->assertEquals('business', $fallbackReply['mode']);
        $this->assertEquals('gemini', $fallbackReply['grounding']['fallback_from'] ?? null);

        Config::set('services.gemini.api_key', null);
    }

    public function test_personal_and_business_chat_endpoints_with_memory_and_isolation(): void
    {
        $this->actingAs($this->superAdmin);

        // 1. Casual chat in Personal Mode
        $resCasual = $this->postJson(route('intelligence.assistant.chat'), [
            'message' => 'Hari ini capek banget, rekomendasi film dong.',
            'mode' => 'personal',
        ]);
        $resCasual->assertStatus(200)
            ->assertJson([
                'success' => true,
                'mode' => 'personal',
                'provider' => 'local_heuristic',
            ]);

        $convId = $resCasual->json('conversation_id');

        // 2. Business question in same or new conversation
        $resBiz = $this->postJson(route('intelligence.assistant.chat'), [
            'message' => 'Berapa omzet hotel dalam SAR dan IDR saat ini?',
            'mode' => 'auto',
        ]);
        $resBiz->assertStatus(200)
            ->assertJson([
                'success' => true,
                'mode' => 'business',
                'intent' => 'hotel_intelligence',
            ]);
        $bizConvId = $resBiz->json('conversation_id');
        $msgId = $resBiz->json('message_id');

        // 3. Follow-up question inherits hotel_intelligence topic
        $resFollowUp = $this->postJson(route('intelligence.assistant.chat'), [
            'message' => 'Bagaimana dibandingkan bulan lalu?',
            'conversation_id' => $bizConvId,
            'mode' => 'auto',
        ]);
        $resFollowUp->assertStatus(200)
            ->assertJson([
                'success' => true,
                'mode' => 'business',
                'intent' => 'hotel_intelligence',
            ]);

        // 4. Feedback endpoint works for owner
        $this->postJson(route('intelligence.assistant.feedback', $msgId), ['feedback' => 'helpful'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'feedback' => 'helpful']);

        // 5. User isolation: another user cannot access or clear superAdmin's conversation
        $this->actingAs($this->financeUser);
        $this->postJson(route('intelligence.assistant.feedback', $msgId), ['feedback' => 'unhelpful'])
            ->assertStatus(403);
        $this->delete(route('intelligence.assistant.clear', $convId))
            ->assertStatus(403);
    }

    public function test_executive_briefing_and_dashboard_render_three_business_lines(): void
    {
        $briefingService = app(ExecutiveBriefingService::class);
        $daily = $briefingService->getDailyBriefing();
        $weekly = $briefingService->getWeeklyReview();
        $monthly = $briefingService->getMonthlyReview();

        $this->assertArrayHasKey('priorities', $daily);
        $this->assertLessThanOrEqual(3, count($daily['priorities']));
        $this->assertArrayHasKey('consolidated', $daily);
        $this->assertArrayHasKey('hotel', $weekly);
        $this->assertArrayHasKey('haji_umrah', $monthly);

        $this->actingAs($this->superAdmin);
        $this->get(route('intelligence.dashboard'))
            ->assertStatus(200)
            ->assertSee('Executive Briefing')
            ->assertSee('3 Prioritas Manajemen');
    }

    public function test_proactive_alert_deduplication_and_controlled_execution_approval(): void
    {
        $hotel = Hotel::create([
            'code' => 'HTL-MAK-TEST',
            'name' => 'Hotel Test Makkah',
            'city' => 'Makkah',
            'country' => 'Saudi Arabia',
        ]);
        $cust = HotelCustomer::create([
            'customer_code' => 'CUST-TEST-01',
            'name' => 'Agen Test',
            'customer_type' => 'travel_agency',
        ]);
        $res = \App\Models\HotelReservation::create([
            'reservation_number' => 'RES-TEST-01',
            'customer_id' => $cust->id,
            'business_model' => 'reseller',
            'booking_date' => now()->toDateString(),
            'check_in_date' => now()->addDays(10)->toDateString(),
            'check_out_date' => now()->addDays(15)->toDateString(),
            'status' => 'pending',
            'payment_status' => 'belum_bayar',
        ]);
        HotelInvoice::create([
            'invoice_number' => 'INV-HTL-OVERDUE-01',
            'reservation_id' => $res->id,
            'customer_id' => $cust->id,
            'invoice_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDays(1)->toDateString(),
            'total_amount_sar' => 5000,
            'remaining_amount_sar' => 5000,
            'total_amount_idr' => 24250000,
            'remaining_amount_idr' => 24250000,
            'status' => 'issued',
        ]);

        $alertService = app(AlertCenterService::class);
        $scan1 = $alertService->scanAndGenerateAlerts();
        $this->assertGreaterThan(0, $scan1['new_alerts_count']);
        $this->assertDatabaseHas('smart_insights', [
            'category' => 'hotel',
            'source_entity_type' => 'hotel_invoice',
            'status' => 'active',
        ]);

        // Second scan must NOT duplicate active hotel alerts
        $countBefore = SmartInsight::where('category', 'hotel')->where('status', 'active')->count();
        $alertService->scanAndGenerateAlerts();
        $countAfter = SmartInsight::where('category', 'hotel')->where('status', 'active')->count();
        $this->assertEquals($countBefore, $countAfter);

        // Controlled Execution Proposal + Approval workflow
        $this->actingAs($this->superAdmin);
        $this->post(route('intelligence.automation.proposals.generate'))->assertRedirect();
        $proposal = AiActionProposal::where('action_type', 'hotel_followup')->firstOrFail();
        $this->assertEquals('pending_approval', $proposal->status);

        // Finance user without intelligence.manage must receive 403
        $this->actingAs($this->financeUser);
        $this->post(route('intelligence.automation.proposals.approve', $proposal))->assertStatus(403);

        // Admin with intelligence.manage approves
        $this->actingAs($this->superAdmin);
        $this->post(route('intelligence.automation.proposals.approve', $proposal))->assertRedirect();
        $proposal->refresh();
        $this->assertEquals('approved', $proposal->status);
        $this->assertEquals($this->superAdmin->id, $proposal->approved_by);
    }

    public function test_user_preferences_can_be_saved(): void
    {
        $this->actingAs($this->superAdmin);

        $this->post(route('intelligence.assistant.preferences'), [
            'preferred_language' => 'id',
            'conversation_tone' => 'casual',
            'response_length' => 'concise',
            'default_mode' => 'personal',
            'custom_instructions' => 'Sapa dengan ramah.',
        ])->assertRedirect();

        $this->assertDatabaseHas('ai_user_preferences', [
            'user_id' => $this->superAdmin->id,
            'conversation_tone' => 'casual',
            'response_length' => 'concise',
            'default_mode' => 'personal',
        ]);
    }
}
