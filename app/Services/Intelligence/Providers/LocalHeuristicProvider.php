<?php

namespace App\Services\Intelligence\Providers;

use App\Models\Departure;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\HotelInvoice;
use App\Models\HotelReservation;
use App\Models\Invoice;
use App\Models\Jamaah;
use App\Models\Registration;
use App\Services\Hotel\ExchangeRateService;
use App\Services\Intelligence\Contracts\AiProviderInterface;
use Carbon\Carbon;

class LocalHeuristicProvider implements AiProviderInterface
{
    public function isAvailable(): bool
    {
        return true;
    }

    public function getProviderName(): string
    {
        return 'local_heuristic';
    }

    public function chat(string $prompt, array $context = [], array $history = []): array
    {
        $mode = $context['_mode'] ?? 'business';
        $intent = $context['_intent'] ?? null;

        if ($mode === 'personal') {
            return $this->handlePersonalMode($prompt, (string) ($intent ?? 'general_conversation'), $context, $history);
        }

        return $this->handleBusinessMode($prompt, $intent, $context, $history);
    }

    /**
     * Handle Personal Companion Mode without touching company database.
     */
    protected function handlePersonalMode(string $prompt, string $intent, array $context, array $history): array
    {
        $lower = mb_strtolower(trim($prompt));
        $userName = $context['user_name'] ?? 'teman';
        $hour = (int) now()->format('H');
        $timeGreeting = $hour < 11 ? 'pagi' : ($hour < 15 ? 'siang' : ($hour < 18 ? 'sore' : 'malam'));

        $grounding = [
            'engine' => 'Al Ghifari Local Companion (Fallback Deterministik)',
            'mode' => 'personal',
            'intent' => $intent,
            'timestamp' => now()->toIso8601String(),
            'is_generative' => false,
            'database_accessed' => false,
        ];

        $content = match ($intent) {
            'casual_greeting' => $this->pickVariation($prompt, [
                "Halo! Selamat {$timeGreeting}. Saya siap menemani. Ada yang ingin dibahas hari ini, atau mau ngobrol santai dulu?",
                "Hai {$userName}, selamat {$timeGreeting}! Bagaimana kabarmu hari ini? Cerita saja kalau ada yang sedang dipikirkan.",
                "Selamat {$timeGreeting}! Senang bisa ngobrol lagi. Lagi santai atau sedang ada agenda padat hari ini?",
            ]),
            'emotional_companion' => $this->pickVariation($prompt, [
                "Wah, sepertinya hari ini cukup menguras energi ya. Tarik napas sebentar, istirahat sejenak tidak apa-apa. Kalau mau cerita soal apa yang bikin capek, saya siap mendengarkan.",
                "Kedengarannya hari yang cukup berat. Kadang kita memang perlu jeda sebentar sebelum lanjut lagi. Mau ngobrol santai atau saya bantu rapikan daftar tugas biar lebih ringan?",
            ]),
            'entertainment_hobby' => $this->buildEntertainmentReply($lower),
            'productivity_planning' => $this->buildPlanningReply($prompt, $lower),
            'creative_writing_learning' => $this->buildCreativeReply($prompt, $lower, $history),
            default => "Menarik sekali topiknya! Saat ini saya berjalan di mode lokal (LOCAL_HEURISTIC) sehingga kemampuan pengetahuan umum terbuka saya terbatas dibanding mesin AI generatif seperti Gemini. "
                . "Namun saya tetap bisa menemani kamu ngobrol santai, membantu menyusun jadwal kegiatan, to-do list, atau brainstorming ide. Mau bahas yang mana dulu?",
        };

        return [
            'content' => $content,
            'tokens_used' => 95,
            'grounding' => $grounding,
            'provider' => $this->getProviderName(),
        ];
    }

    protected function buildEntertainmentReply(string $lower): string
    {
        if (str_contains($lower, 'film') || str_contains($lower, 'nonton')) {
            return "Boleh banget! Kamu lagi ingin tontonan yang seperti apa malam ini—thriller yang bikin mikir, komedi ringan buat pelepas penat, action, atau dokumenter inspiratif?";
        }
        if (str_contains($lower, 'musik') || str_contains($lower, 'lagu')) {
            return "Asyik, musik memang paling pas buat mengubah suasana. Kamu lagi suka dengerin genre apa—akustik santai, pop, nasyid modern, atau instrumental buat fokus kerja?";
        }

        return "Seru nih bahas hobi dan hiburan! Ceritain dong aktivitas apa yang paling bikin kamu rileks belakangan ini?";
    }

    protected function buildPlanningReply(string $prompt, string $lower): string
    {
        return "Siap, mari kita susun rencana yang rapi tapi realistis:\n"
            . "1. **Prioritas Utama (1-2 hal paling penting)** — selesaikan saat energi masih penuh.\n"
            . "2. **Tugas Pendukung** — kelompokkan yang mirip agar tidak bolak-balik ganti fokus.\n"
            . "3. **Waktu Istirahat** — sisipkan jeda 10-15 menit di sela agenda.\n\n"
            . "Catatan: Saya belum membuat pengingat otomatis ke sistem karena mode ini hanya menyusun draf rencana. Mau kamu sebutkan daftar kegiatan yang perlu diurutkan?";
    }

    protected function buildCreativeReply(string $prompt, string $lower, array $history): string
    {
        $lastAssistant = collect($history)->where('role', 'assistant')->last()['content'] ?? '';
        if (str_contains(mb_strtolower($lastAssistant), 'hotel') || str_contains($lower, 'keuntungan')) {
            return "Kalau dilihat dari sisi perhitungannya, keuntungan akuntansi baru bisa dihitung valid kalau harga modal dan biaya langsung sudah tercatat lengkap. Kita bisa membedakan omzet kotor, arus kas masuk, dan margin bersih per transaksi.";
        }

        return "Ide yang bagus! Supaya hasilnya pas dengan kebutuhanmu, coba sebutkan target audiens atau poin utama yang ingin ditonjolkan—nanti kita susun kerangkanya bareng-bareng.";
    }

    protected function pickVariation(string $seed, array $options): string
    {
        $index = abs(crc32($seed . date('i'))) % count($options);
        return $options[$index];
    }

    /**
     * Handle Business Mode using structured BusinessContextEngine data or deterministic queries.
     */
    protected function handleBusinessMode(string $prompt, ?string $intent, array $context, array $history): array
    {
        $promptLower = mb_strtolower($prompt);
        $hasFinancialAccess = (bool) ($context['has_financial_access'] ?? $context['permissions']['financial'] ?? true);

        $grounding = [
            'engine' => 'Al Ghifari Local Business Intelligence (Deterministik)',
            'mode' => 'business',
            'intent' => $intent ?? 'business_general',
            'timestamp' => now()->toIso8601String(),
            'is_generative' => false,
            'database_synced' => true,
        ];

        // 1. Hotel Business Intelligence (and follow-ups)
        if ($intent === 'hotel_intelligence' || str_contains($promptLower, 'hotel') || str_contains($promptLower, 'kamar') || str_contains($promptLower, 'kurs') || str_contains($promptLower, 'sar') || str_contains($promptLower, 'riyal') || str_contains($promptLower, 'allotment')) {
            return $this->respondHotelIntelligence($promptLower, $context, $grounding, $hasFinancialAccess);
        }

        // 2. Advanced Financial Reasoning
        if ($intent === 'financial_reasoning' || str_contains($promptLower, 'uang') || str_contains($promptLower, 'bayar') || str_contains($promptLower, 'piutang') || str_contains($promptLower, 'tagih') || str_contains($promptLower, 'kas') || str_contains($promptLower, 'laba') || str_contains($promptLower, 'rugi') || str_contains($promptLower, 'pengeluaran') || str_contains($promptLower, 'margin')) {
            if (!$hasFinancialAccess) {
                return [
                    'content' => 'Maaf, akun Anda tidak memiliki izin akses finansial (`intelligence.financial`). Silakan hubungi administrator atau gunakan pertanyaan operasional non-finansial.',
                    'tokens_used' => 40,
                    'grounding' => $grounding,
                    'provider' => $this->getProviderName(),
                ];
            }
            return $this->respondFinancialReasoning($promptLower, $context, $grounding);
        }

        // 3. Executive Briefing / Report Request
        if ($intent === 'executive_briefing' || $intent === 'report_generation') {
            return $this->respondExecutiveSummary($context, $grounding, $hasFinancialAccess);
        }

        // 4. Jamaah & Pendaftaran
        if ($intent === 'jamaah_crm' || str_contains($promptLower, 'jamaah') || str_contains($promptLower, 'daftar') || str_contains($promptLower, 'peserta')) {
            $totalJamaah = Jamaah::count();
            $activeJamaah = Jamaah::where('status', 'aktif')->count();
            $totalRegistrations = Registration::count();
            $activeRegistrations = Registration::where('status', '!=', 'batal')->count();
            $cancelledRegistrations = Registration::where('status', 'batal')->count();

            $grounding['sources'] = ['jamaahs', 'registrations'];
            $grounding['period'] = 'Keseluruhan Data Aktif';

            $content = "### Ringkasan Data Jamaah & Pendaftaran\n\n" .
                "- **Total Master Jamaah**: " . number_format($totalJamaah, 0, ',', '.') . " orang\n" .
                "- **Jamaah Status Aktif**: " . number_format($activeJamaah, 0, ',', '.') . " orang\n" .
                "- **Total Riwayat Registrasi**: " . number_format($totalRegistrations, 0, ',', '.') . " transaksi\n" .
                "- **Registrasi Berjalan (Non-Batal)**: " . number_format($activeRegistrations, 0, ',', '.') . " jamaah\n" .
                "- **Registrasi Dibatalkan**: " . number_format($cancelledRegistrations, 0, ',', '.') . " jamaah\n\n" .
                "**Rekomendasi**:\n" .
                "- Periksa kelengkapan dokumen KTP & Paspor jamaah aktif pada kloter terdekat melalui menu *Smart Document Intelligence*.";

            return [
                'content' => $content,
                'tokens_used' => 120,
                'grounding' => $grounding,
                'provider' => $this->getProviderName(),
            ];
        }

        // 5. Departures & Kloter
        if ($intent === 'departure_operations' || str_contains($promptLower, 'berangkat') || str_contains($promptLower, 'kloter') || str_contains($promptLower, 'jadwal') || str_contains($promptLower, 'departure')) {
            $upcomingDepartures = Departure::where('departure_date', '>=', now())
                ->where('status', '!=', 'dibatalkan')
                ->orderBy('departure_date', 'asc')
                ->take(5)
                ->get();

            $grounding['sources'] = ['departures', 'packages'];
            $grounding['count'] = $upcomingDepartures->count();

            $content = "### Status Keberangkatan & Kloter Mendatang\n\n";
            if ($upcomingDepartures->isEmpty()) {
                $content .= "Saat ini belum ada jadwal keberangkatan aktif yang terdaftar untuk periode mendatang.\n";
            } else {
                foreach ($upcomingDepartures as $dep) {
                    $filled = $dep->registrations()->where('status', '!=', 'batal')->count();
                    $daysRemaining = Carbon::parse($dep->departure_date)->diffInDays(now(), false);
                    $daysLabel = $daysRemaining < 0 ? abs($daysRemaining) . " hari lagi" : "hari ini";
                    $content .= "- **Kloter {$dep->code}** (" . Carbon::parse($dep->departure_date)->format('d M Y') . ", {$daysLabel}): Terisi {$filled}/{$dep->quota} seat (" . ($dep->quota > 0 ? round(($filled / $dep->quota) * 100) : 0) . "%).\n";
                }
            }

            return [
                'content' => $content,
                'tokens_used' => 130,
                'grounding' => $grounding,
                'provider' => $this->getProviderName(),
            ];
        }

        // 6. Equipment & Logistics
        if ($intent === 'equipment_logistics' || str_contains($promptLower, 'stok') || str_contains($promptLower, 'logistik') || str_contains($promptLower, 'perlengkapan') || str_contains($promptLower, 'barang') || str_contains($promptLower, 'koper')) {
            $lowStockItems = Equipment::whereColumn('stock', '<=', 'min_stock')->where('is_active', true)->get();
            $totalItems = Equipment::count();

            $grounding['sources'] = ['equipments', 'equipment_mutations'];

            $content = "### Status Logistik & Perlengkapan Jamaah\n\n" .
                "- **Total Jenis Barang Terdaftar**: " . number_format($totalItems, 0, ',', '.') . " item\n";

            if ($lowStockItems->isNotEmpty()) {
                $content .= "- **Peringatan Stok Menipis (" . $lowStockItems->count() . " item)**:\n";
                foreach ($lowStockItems as $item) {
                    $content .= "  - **{$item->name}**: Sisa {$item->stock} {$item->unit} (Min: {$item->min_stock} {$item->unit})\n";
                }
            } else {
                $content .= "- Seluruh perlengkapan saat ini berada di atas ambang batas minimum stok aman (atau belum ada data item terdaftar).\n";
            }

            return [
                'content' => $content,
                'tokens_used' => 110,
                'grounding' => $grounding,
                'provider' => $this->getProviderName(),
            ];
        }

        return $this->respondExecutiveSummary($context, $grounding, $hasFinancialAccess);
    }

    protected function respondHotelIntelligence(string $promptLower, array $context, array $grounding, bool $hasFinancialAccess): array
    {
        $totalHotels = Hotel::count();
        $totalReservations = HotelReservation::where('status', '!=', 'cancelled')->count();
        $totalRoomsSold = HotelReservation::where('status', '!=', 'cancelled')->sum('total_rooms');

        $fxService = new ExchangeRateService();
        $currentFx = $fxService->getLatestRate('SAR', 'IDR');

        $topHotel = Hotel::withCount('reservationItems')
            ->orderBy('reservation_items_count', 'desc')
            ->first();

        $grounding['sources'] = ['hotels', 'hotel_reservations', 'hotel_invoices', 'hotel_exchange_rates'];
        $grounding['live_rate'] = $currentFx['rate'];

        $content = "### Analisis Bisnis Hotel & Multi-Currency (SAR/IDR)\n\n" .
            "- **Kurs Acuan Saat Ini**: **1 SAR = Rp " . number_format($currentFx['rate'], 2, ',', '.') . "** (Sumber: {$currentFx['provider']} &bull; Status: " . strtoupper($currentFx['status']) . ")\n" .
            "- **Total Hotel Mitra**: " . number_format($totalHotels, 0, ',', '.') . " hotel\n" .
            "- **Total Reservasi Aktif**: " . number_format($totalReservations, 0, ',', '.') . " transaksi (" . number_format($totalRoomsSold, 0, ',', '.') . " kamar terjual)\n";

        if ($hasFinancialAccess) {
            $hotelCtx = $context['hotel']['overall_financials'] ?? null;
            $totalHotelSalesSar = $hotelCtx['total_sales_sar'] ?? (float) HotelInvoice::where('status', '!=', 'batal')->sum('total_amount_sar');
            $totalHotelSalesIdr = $hotelCtx['total_sales_idr'] ?? (float) HotelInvoice::where('status', '!=', 'batal')->sum('total_amount_idr');
            $totalHotelPaidSar = $hotelCtx['cash_collected_sar'] ?? (float) HotelInvoice::where('status', '!=', 'batal')->sum('paid_amount_sar');
            $totalHotelOutstandingSar = $hotelCtx['receivables_sar'] ?? (float) HotelInvoice::where('status', '!=', 'batal')->sum('remaining_amount_sar');
            $fxGainLoss = $hotelCtx['fx_gain_loss_idr'] ?? 0;

            $content .= "- **Omzet Invoice Hotel (SAR)**: **SAR " . number_format($totalHotelSalesSar, 2, ',', '.') . "**\n" .
                "- **Ekuivalen IDR (Kurs Snapshot)**: **Rp " . number_format($totalHotelSalesIdr, 0, ',', '.') . "**\n" .
                "- **Kas Masuk Diterima (SAR)**: SAR " . number_format($totalHotelPaidSar, 2, ',', '.') . "\n" .
                "- **Piutang Hotel (Outstanding)**: SAR " . number_format($totalHotelOutstandingSar, 2, ',', '.') . "\n" .
                "- **Realized FX Gain/Loss**: " . ($fxGainLoss >= 0 ? '+' : '') . "Rp " . number_format($fxGainLoss, 0, ',', '.') . "\n";

            if (str_contains($promptLower, 'bulan lalu') && isset($context['hotel']['this_month'], $context['hotel']['last_month'])) {
                $thisMonthSar = $context['hotel']['this_month']['total_sales_sar'];
                $lastMonthSar = $context['hotel']['last_month']['total_sales_sar'];
                $content .= "\n**Perbandingan Periode**:\n" .
                    "- Bulan Ini: SAR " . number_format($thisMonthSar, 2, ',', '.') . "\n" .
                    "- Bulan Lalu: SAR " . number_format($lastMonthSar, 2, ',', '.') . "\n";
            }

            if (isset($context['hotel']['has_cost_data']) && !$context['hotel']['has_cost_data']) {
                $content .= "\n*Catatan Transparansi*: Biaya pengadaan/modal kamar belum tercatat lengkap sehingga laba bersih hotel belum dapat dihitung secara akurat.\n";
            }
        }

        if ($topHotel) {
            $content .= "- **Hotel Terlaris**: {$topHotel->name} ({$topHotel->city})\n";
        }

        return [
            'content' => $content,
            'tokens_used' => 165,
            'grounding' => $grounding,
            'provider' => $this->getProviderName(),
        ];
    }

    protected function respondFinancialReasoning(string $promptLower, array $context, array $grounding): array
    {
        $totalInvoiced = (float) Invoice::where('status', '!=', 'batal')->sum('total_amount');
        $totalPaid = (float) Invoice::where('status', '!=', 'batal')->sum('paid_amount');
        $totalOutstanding = (float) Invoice::where('status', '!=', 'batal')->sum('remaining_amount');
        $unpaidCount = Invoice::whereIn('status', ['belum_bayar', 'sebagian'])->count();
        $totalExpense = (float) Expense::where('is_cancelled', false)->sum('amount');
        $netCashFlow = $totalPaid - $totalExpense;
        $collectionRate = $totalInvoiced > 0 ? round(($totalPaid / $totalInvoiced) * 100, 2) : 0;

        $grounding['sources'] = ['invoices', 'payments', 'expenses'];

        $content = "### Analisis Keuangan & Arus Kas Operasional\n\n" .
            "- **Nilai Invoice Terbit**: Rp " . number_format($totalInvoiced, 0, ',', '.') . "\n" .
            "- **Penerimaan Kas Masuk (Cash In)**: Rp " . number_format($totalPaid, 0, ',', '.') . " (Collection Rate: {$collectionRate}%)\n" .
            "- **Sisa Piutang (Receivable)**: Rp " . number_format($totalOutstanding, 0, ',', '.') . " ({$unpaidCount} invoice belum lunas)\n" .
            "- **Total Pengeluaran Operasional**: Rp " . number_format($totalExpense, 0, ',', '.') . "\n" .
            "- **Net Operating Cash Flow**: Rp " . number_format($netCashFlow, 0, ',', '.') . "\n\n";

        if ($netCashFlow < 0) {
            $content .= "**Penjelasan Arus Kas Negatif**: Pengeluaran kas tercatat lebih besar dari penerimaan kas masuk. Hal ini bukan otomatis berarti kerugian akuntansi apabila pengeluaran tersebut merupakan biaya dibayar di muka untuk kloter mendatang.\n";
        }

        if (!empty($context['finance']['top_expense_categories'])) {
            $content .= "\n**Kategori Pengeluaran Terbesar**:\n";
            foreach (array_slice($context['finance']['top_expense_categories'], 0, 3) as $cat) {
                $content .= "- {$cat['category_name']}: Rp " . number_format((float) $cat['total_amount'], 0, ',', '.') . "\n";
            }
        }

        return [
            'content' => $content,
            'tokens_used' => 170,
            'grounding' => $grounding,
            'provider' => $this->getProviderName(),
        ];
    }

    protected function respondExecutiveSummary(array $context, array $grounding, bool $hasFinancialAccess): array
    {
        $activeJamaah = Jamaah::where('status', 'aktif')->count();
        $upcomingDeparturesCount = Departure::where('departure_date', '>=', now())->where('status', '!=', 'dibatalkan')->count();
        $hotelCount = Hotel::count();
        $grounding['sources'] = ['jamaahs', 'departures', 'hotels'];

        $content = "### Ringkasan Eksekutif Al Ghifari Haramain\n\n" .
            "- **Operasional Haji & Umrah**: **" . number_format($activeJamaah, 0, ',', '.') . " jamaah aktif** dan **{$upcomingDeparturesCount} kloter** mendatang.\n" .
            "- **Bisnis Hotel**: **{$hotelCount} hotel mitra** terdaftar.\n";

        if ($hasFinancialAccess) {
            $totalOutstanding = (float) Invoice::where('status', '!=', 'batal')->sum('remaining_amount');
            $hotelReceivableSar = (float) HotelInvoice::where('status', '!=', 'batal')->sum('remaining_amount_sar');
            $content .= "- **Piutang Haji/Umrah**: Rp " . number_format($totalOutstanding, 0, ',', '.') . "\n" .
                "- **Piutang Hotel**: SAR " . number_format($hotelReceivableSar, 2, ',', '.') . "\n";
        }

        $content .= "\nSilakan ajukan pertanyaan spesifik (contoh: *analisis arus kas*, *omzet hotel SAR/IDR*, atau *kesiapan kloter terdekat*).";

        return [
            'content' => $content,
            'tokens_used' => 140,
            'grounding' => $grounding,
            'provider' => $this->getProviderName(),
        ];
    }
}
