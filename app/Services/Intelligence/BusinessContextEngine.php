<?php

namespace App\Services\Intelligence;

use App\Models\Departure;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\HotelCost;
use App\Models\HotelInvoice;
use App\Models\HotelPayment;
use App\Models\HotelReservation;
use App\Models\Invoice;
use App\Models\Jamaah;
use App\Models\Registration;
use App\Models\SmartInsight;
use App\Models\User;
use App\Services\Hotel\ExchangeRateService;
use App\Services\Hotel\HotelFinancialService;
use Carbon\Carbon;

class BusinessContextEngine
{
    public function __construct(
        protected FinancialIntelligenceService $financialIntelligence,
        protected DepartureIntelligenceService $departureIntelligence,
        protected HotelFinancialService $hotelFinancial,
        protected ExchangeRateService $fxService
    ) {
    }

    /**
     * Build a role-aware, minimized, structured business context.
     * NEVER includes sensitive PII (NIK, passport_number, personal phone numbers).
     */
    public function buildContext(User $user, string $intent = 'business_general'): array
    {
        $canViewFinancial = $user->can('intelligence.financial') || $user->can('finance.view');
        $canViewHotelFinance = $user->can('hotel.finance') || $canViewFinancial;

        $context = [
            'generated_at' => now()->toIso8601String(),
            'user_role' => $user->roles->pluck('name')->first() ?? 'Staff',
            'permissions' => [
                'financial' => $canViewFinancial,
                'hotel_finance' => $canViewHotelFinance,
            ],
            'modules_included' => [],
        ];

        // 1. Haji & Umrah Operational Summary (Safe aggregate)
        if (in_array($intent, ['business_general', 'executive_briefing', 'jamaah_crm', 'departure_operations', 'report_generation', 'alert_monitoring'])) {
            $context['haji_umrah'] = $this->getHajiUmrahContext();
            $context['modules_included'][] = 'Haji & Umrah Operations';
        }

        // 2. Finance Summary (Only if authorized)
        if ($canViewFinancial && in_array($intent, ['business_general', 'executive_briefing', 'financial_reasoning', 'report_generation', 'alert_monitoring'])) {
            $context['finance'] = $this->getFinanceContext();
            $context['modules_included'][] = 'Finance & ProfitLoss';
        }

        // 3. Hotel Business & Multi-Currency SAR/IDR Summary
        if (in_array($intent, ['business_general', 'executive_briefing', 'hotel_intelligence', 'financial_reasoning', 'report_generation'])) {
            $context['hotel'] = $this->getHotelContext($canViewHotelFinance);
            $context['modules_included'][] = 'Hotel Business Management';
        }

        // 4. Equipment & Logistics
        if (in_array($intent, ['business_general', 'equipment_logistics', 'executive_briefing'])) {
            $context['equipment'] = $this->getEquipmentContext();
            $context['modules_included'][] = 'Equipment & Logistics';
        }

        // 5. Active Alerts Summary
        if (in_array($intent, ['business_general', 'executive_briefing', 'alert_monitoring', 'financial_reasoning'])) {
            $context['alerts'] = $this->getAlertSummary();
            $context['modules_included'][] = 'Smart Alert Center';
        }

        return $context;
    }

    protected function getHajiUmrahContext(): array
    {
        $upcomingDepartures = Departure::where('departure_date', '>=', Carbon::today())
            ->where('status', '!=', 'dibatalkan')
            ->orderBy('departure_date', 'asc')
            ->take(5)
            ->get()
            ->map(function (Departure $dep) {
                $filled = $dep->registrations()->where('status', '!=', 'batal')->count();
                return [
                    'code' => $dep->code,
                    'departure_date' => $dep->departure_date,
                    'quota' => $dep->quota,
                    'filled' => $filled,
                    'occupancy_percent' => $dep->quota > 0 ? round(($filled / $dep->quota) * 100, 1) : 0,
                    'status' => $dep->status,
                ];
            })
            ->values()
            ->toArray();

        return [
            'total_jamaah' => Jamaah::count(),
            'active_jamaah' => Jamaah::where('status', 'aktif')->count(),
            'active_registrations' => Registration::where('status', '!=', 'batal')->count(),
            'cancelled_registrations' => Registration::where('status', 'batal')->count(),
            'upcoming_departures_count' => count($upcomingDepartures),
            'upcoming_departures' => $upcomingDepartures,
        ];
    }

    protected function getFinanceContext(): array
    {
        $health = $this->financialIntelligence->getFinancialHealthIndicators();
        $aging = $this->financialIntelligence->getAgingReceivables();

        $now = Carbon::now();
        $thisMonthStart = $now->copy()->startOfMonth()->toDateString();
        $thisMonthEnd = $now->copy()->endOfMonth()->toDateString();
        $lastMonthStart = $now->copy()->subMonth()->startOfMonth()->toDateString();
        $lastMonthEnd = $now->copy()->subMonth()->endOfMonth()->toDateString();

        $topExpenseCategories = Expense::query()
            ->leftJoin('transaction_categories', 'expenses.category_id', '=', 'transaction_categories.id')
            ->where('expenses.is_cancelled', false)
            ->selectRaw('COALESCE(transaction_categories.name, "Operasional Umum") as category_name, SUM(expenses.amount) as total_amount')
            ->groupBy('category_name')
            ->orderByDesc('total_amount')
            ->take(5)
            ->get()
            ->toArray();

        $thisMonthPaid = (float) Invoice::where('status', '!=', 'batal')
            ->whereBetween('created_at', [$thisMonthStart, $thisMonthEnd . ' 23:59:59'])
            ->sum('paid_amount');
        $lastMonthPaid = (float) Invoice::where('status', '!=', 'batal')
            ->whereBetween('created_at', [$lastMonthStart, $lastMonthEnd . ' 23:59:59'])
            ->sum('paid_amount');

        $thisMonthExpense = (float) Expense::where('is_cancelled', false)
            ->whereBetween('expense_date', [$thisMonthStart, $thisMonthEnd])
            ->sum('amount');
        $lastMonthExpense = (float) Expense::where('is_cancelled', false)
            ->whereBetween('expense_date', [$lastMonthStart, $lastMonthEnd])
            ->sum('amount');

        return [
            'health_indicators' => $health,
            'aging_receivables' => [
                'total_receivables' => $aging['total_receivables'],
                'overdue_31_60_days' => $aging['overdue_31_60_days'],
                'overdue_over_60_days' => $aging['overdue_over_60_days'],
                'unpaid_count' => count($aging['overdue_items']),
            ],
            'top_expense_categories' => $topExpenseCategories,
            'period_comparison' => [
                'this_month_paid_idr' => $thisMonthPaid,
                'last_month_paid_idr' => $lastMonthPaid,
                'this_month_expense_idr' => $thisMonthExpense,
                'last_month_expense_idr' => $lastMonthExpense,
            ],
        ];
    }

    protected function getHotelContext(bool $includeFinancials): array
    {
        $fx = $this->fxService->getLatestRate('SAR', 'IDR');
        $topHotel = Hotel::withCount('reservationItems')
            ->orderByDesc('reservation_items_count')
            ->first();

        $data = [
            'exchange_rate' => [
                'pair' => 'SAR/IDR',
                'rate' => (float) $fx['rate'],
                'provider' => $fx['provider'],
                'status' => $fx['status'],
                'fetched_at' => (string) $fx['fetched_at'],
            ],
            'total_hotels' => Hotel::count(),
            'active_reservations_count' => HotelReservation::where('status', '!=', 'cancelled')->count(),
            'cancelled_reservations_count' => HotelReservation::where('status', 'cancelled')->count(),
            'total_rooms_sold' => (int) HotelReservation::where('status', '!=', 'cancelled')->sum('total_rooms'),
            'top_hotel' => $topHotel ? [
                'name' => $topHotel->name,
                'city' => $topHotel->city,
                'bookings_count' => $topHotel->reservation_items_count,
            ] : null,
        ];

        if ($includeFinancials) {
            $now = Carbon::now();
            $thisMonthSummary = $this->hotelFinancial->getHotelFinancialSummary(
                $now->copy()->startOfMonth()->toDateString(),
                $now->copy()->endOfMonth()->toDateString()
            );
            $lastMonthSummary = $this->hotelFinancial->getHotelFinancialSummary(
                $now->copy()->subMonth()->startOfMonth()->toDateString(),
                $now->copy()->subMonth()->endOfMonth()->toDateString()
            );

            $data['overall_financials'] = $this->hotelFinancial->getHotelFinancialSummary();
            $data['this_month'] = $thisMonthSummary;
            $data['last_month'] = $lastMonthSummary;
            $data['has_cost_data'] = HotelCost::count() > 0 || (float) HotelReservation::where('status', '!=', 'cancelled')->sum('total_purchase_cost_sar') > 0;
        }

        return $data;
    }

    protected function getEquipmentContext(): array
    {
        $lowStock = Equipment::whereColumn('stock', '<=', 'min_stock')
            ->where('is_active', true)
            ->get(['name', 'stock', 'min_stock', 'unit'])
            ->toArray();

        return [
            'total_items' => Equipment::count(),
            'low_stock_count' => count($lowStock),
            'low_stock_items' => $lowStock,
        ];
    }

    protected function getAlertSummary(): array
    {
        $active = SmartInsight::where('status', 'active')
            ->orderByRaw("CASE WHEN level = 'critical' THEN 1 WHEN level = 'warning' THEN 2 ELSE 3 END")
            ->take(5)
            ->get(['category', 'level', 'title'])
            ->toArray();

        return [
            'total_active' => SmartInsight::where('status', 'active')->count(),
            'critical_count' => SmartInsight::where('status', 'active')->where('level', 'critical')->count(),
            'warning_count' => SmartInsight::where('status', 'active')->where('level', 'warning')->count(),
            'top_alerts' => $active,
        ];
    }
}
