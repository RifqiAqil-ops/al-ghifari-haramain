<?php

namespace App\Services\Intelligence;

use App\Models\Departure;
use App\Models\Expense;
use App\Models\HotelInvoice;
use App\Models\HotelReservation;
use App\Models\Invoice;
use App\Models\Jamaah;
use App\Models\Payment;
use App\Models\SmartInsight;
use App\Services\Hotel\ExchangeRateService;
use App\Services\Hotel\HotelFinancialService;
use Carbon\Carbon;

class ExecutiveBriefingService
{
    public function __construct(
        protected FinancialIntelligenceService $financeIntelligence,
        protected HotelFinancialService $hotelFinancial,
        protected ExchangeRateService $fxService
    ) {
    }

    /**
     * Daily Executive Briefing for management dashboard.
     */
    public function getDailyBriefing(): array
    {
        $today = Carbon::today()->toDateString();

        $todayPaidIdr = (float) Payment::where('status', 'valid')
            ->whereDate('payment_date', $today)
            ->sum('amount');

        $todayExpenseIdr = (float) Expense::where('is_cancelled', false)
            ->whereDate('expense_date', $today)
            ->sum('amount');

        $health = $this->financeIntelligence->getFinancialHealthIndicators();
        $hotelSummary = $this->hotelFinancial->getHotelFinancialSummary();
        $consolidated = $this->hotelFinancial->getConsolidatedCompanyMetrics();
        $fx = $this->fxService->getLatestRate('SAR', 'IDR');

        $activeAlerts = SmartInsight::where('status', 'active')
            ->orderByRaw("CASE WHEN level = 'critical' THEN 1 WHEN level = 'warning' THEN 2 ELSE 3 END")
            ->take(5)
            ->get();

        $upcomingCheckIns = HotelReservation::where('status', '!=', 'cancelled')
            ->whereBetween('check_in_date', [$today, Carbon::today()->addDays(7)->toDateString()])
            ->count();

        $priorities = $this->buildThreePriorities($health, $hotelSummary, $activeAlerts->count(), $upcomingCheckIns);

        return [
            'date' => Carbon::today()->translatedFormat('l, d F Y'),
            'today_cash_in_idr' => $todayPaidIdr,
            'today_expense_idr' => $todayExpenseIdr,
            'active_jamaah' => Jamaah::where('status', 'aktif')->count(),
            'upcoming_departures' => Departure::where('departure_date', '>=', $today)->where('status', '!=', 'dibatalkan')->count(),
            'upcoming_hotel_checkins' => $upcomingCheckIns,
            'exchange_rate' => $fx,
            'consolidated' => $consolidated,
            'critical_alerts_count' => SmartInsight::where('status', 'active')->where('level', 'critical')->count(),
            'priorities' => $priorities,
        ];
    }

    /**
     * Weekly Business Review (This week vs Last week).
     */
    public function getWeeklyReview(): array
    {
        $thisWeekStart = Carbon::now()->startOfWeek()->toDateString();
        $thisWeekEnd = Carbon::now()->endOfWeek()->toDateString();
        $lastWeekStart = Carbon::now()->subWeek()->startOfWeek()->toDateString();
        $lastWeekEnd = Carbon::now()->subWeek()->endOfWeek()->toDateString();

        return $this->comparePeriods('Minggu Ini', $thisWeekStart, $thisWeekEnd, 'Minggu Lalu', $lastWeekStart, $lastWeekEnd);
    }

    /**
     * Monthly Business Review (This month vs Last month).
     */
    public function getMonthlyReview(): array
    {
        $thisMonthStart = Carbon::now()->startOfMonth()->toDateString();
        $thisMonthEnd = Carbon::now()->endOfMonth()->toDateString();
        $lastMonthStart = Carbon::now()->subMonth()->startOfMonth()->toDateString();
        $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth()->toDateString();

        return $this->comparePeriods('Bulan Ini', $thisMonthStart, $thisMonthEnd, 'Bulan Lalu', $lastMonthStart, $lastMonthEnd);
    }

    protected function comparePeriods(
        string $currentLabel,
        string $curStart,
        string $curEnd,
        string $prevLabel,
        string $prevStart,
        string $prevEnd
    ): array {
        $curCashIn = (float) Payment::where('status', 'valid')->whereBetween('payment_date', [$curStart, $curEnd])->sum('amount');
        $prevCashIn = (float) Payment::where('status', 'valid')->whereBetween('payment_date', [$prevStart, $prevEnd])->sum('amount');

        $curExpense = (float) Expense::where('is_cancelled', false)->whereBetween('expense_date', [$curStart, $curEnd])->sum('amount');
        $prevExpense = (float) Expense::where('is_cancelled', false)->whereBetween('expense_date', [$prevStart, $prevEnd])->sum('amount');

        $curHotel = $this->hotelFinancial->getHotelFinancialSummary($curStart, $curEnd);
        $prevHotel = $this->hotelFinancial->getHotelFinancialSummary($prevStart, $prevEnd);

        return [
            'current_label' => $currentLabel,
            'previous_label' => $prevLabel,
            'period_range' => "{$curStart} s/d {$curEnd}",
            'haji_umrah' => [
                'current_cash_in_idr' => $curCashIn,
                'previous_cash_in_idr' => $prevCashIn,
                'current_expense_idr' => $curExpense,
                'previous_expense_idr' => $prevExpense,
            ],
            'hotel' => [
                'current_sales_sar' => $curHotel['total_sales_sar'],
                'previous_sales_sar' => $prevHotel['total_sales_sar'],
                'current_cash_sar' => $curHotel['cash_collected_sar'],
                'previous_cash_sar' => $prevHotel['cash_collected_sar'],
            ],
            'unresolved_alerts' => SmartInsight::where('status', 'active')->count(),
        ];
    }

    protected function buildThreePriorities(array $health, array $hotelSummary, int $activeAlertsCount, int $upcomingCheckIns): array
    {
        $priorities = [];

        if ($health['total_outstanding'] > 0) {
            $priorities[] = [
                'title' => 'Penagihan Piutang Haji & Umrah',
                'detail' => 'Sisa piutang berjalan tercatat Rp ' . number_format($health['total_outstanding'], 0, ',', '.') . '. Prioritaskan follow-up invoice jatuh tempo.',
                'level' => 'high',
            ];
        }

        if ($hotelSummary['receivables_sar'] > 0) {
            $priorities[] = [
                'title' => 'Penyelesaian Piutang Hotel (SAR)',
                'detail' => 'Terdapat piutang hotel sebesar SAR ' . number_format($hotelSummary['receivables_sar'], 2, ',', '.') . ' dari ' . $hotelSummary['unpaid_invoices_count'] . ' invoice aktif.',
                'level' => 'high',
            ];
        }

        if ($activeAlertsCount > 0) {
            $priorities[] = [
                'title' => 'Evaluasi ' . $activeAlertsCount . ' Peringatan Operasional Aktif',
                'detail' => 'Tinjau Alert Center untuk menyelesaikan kendala kloter, dokumen, dan pengawasan pengeluaran.',
                'level' => 'medium',
            ];
        }

        if ($upcomingCheckIns > 0 && count($priorities) < 3) {
            $priorities[] = [
                'title' => 'Konfirmasi ' . $upcomingCheckIns . ' Check-in Hotel 7 Hari Ke Depan',
                'detail' => 'Pastikan nomor konfirmasi hotel dan pelunasan telah diverifikasi sebelum tanggal check-in.',
                'level' => 'medium',
            ];
        }

        if (count($priorities) < 3) {
            $priorities[] = [
                'title' => 'Monitoring Likuiditas & Kurs Harian SAR/IDR',
                'detail' => 'Pantau arus kas operasional serta selisih kurs pada transaksi hotel multi-currency.',
                'level' => 'normal',
            ];
        }

        return array_slice($priorities, 0, 3);
    }
}
