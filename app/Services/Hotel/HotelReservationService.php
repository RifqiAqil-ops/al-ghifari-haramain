<?php

namespace App\Services\Hotel;

use App\Models\HotelReservation;
use App\Models\HotelReservationItem;
use App\Models\HotelRoomType;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class HotelReservationService
{
    protected ExchangeRateService $fxService;

    public function __construct(ExchangeRateService $fxService)
    {
        $this->fxService = $fxService;
    }

    /**
     * Create a reservation with multi-room, multi-hotel support and automatic decimal-safe calculation.
     *
     * @throws DomainException
     */
    public function createReservation(array $data): HotelReservation
    {
        return DB::transaction(function () use ($data) {
            if (empty($data['items']) || !is_array($data['items'])) {
                throw new DomainException('Minimal satu baris tipe kamar harus ditambahkan.');
            }

            $latestFx = $this->fxService->getLatestRate('SAR', 'IDR');
            $rateSnapshot = (float) $latestFx['rate'];

            $nextSeq = ((int) HotelReservation::withTrashed()->max('id')) + 1;
            $reservationNumber = $data['reservation_number'] ?? ('RES-HTL-' . date('Ym') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT));
            while (HotelReservation::withTrashed()->where('reservation_number', $reservationNumber)->exists()) {
                $nextSeq++;
                $reservationNumber = 'RES-HTL-' . date('Ym') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            }

            $checkIn = Carbon::parse($data['check_in_date']);
            $checkOut = Carbon::parse($data['check_out_date']);
            $defaultNights = max(1, (int) $checkIn->diffInDays($checkOut));

            $reservation = HotelReservation::create([
                'reservation_number' => $reservationNumber,
                'customer_id' => $data['customer_id'],
                'contract_id' => $data['contract_id'] ?? null,
                'business_model' => $data['business_model'] ?? 'reseller',
                'booking_date' => $data['booking_date'] ?? now()->toDateString(),
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
                'total_nights' => $defaultNights,
                'total_rooms' => 0,
                'total_guests' => $data['total_guests'] ?? 1,
                'exchange_rate_snapshot' => $rateSnapshot,
                'status' => $data['status'] ?? 'pending',
                'payment_status' => 'belum_bayar',
                'confirmation_reference' => $data['confirmation_reference'] ?? null,
                'special_requests' => $data['special_requests'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'handled_by' => $data['handled_by'] ?? auth()->id(),
            ]);

            $totalRooms = 0;
            $totalPurchaseSar = 0.0;
            $totalSellingSar = 0.0;
            $totalCommissionSar = 0.0;

            foreach ($data['items'] as $itemData) {
                $hotelId = (int) ($itemData['hotel_id'] ?? 0);
                $roomTypeId = (int) ($itemData['room_type_id'] ?? 0);

                $roomType = HotelRoomType::where('id', $roomTypeId)
                    ->where('hotel_id', $hotelId)
                    ->first();

                if (!$roomType) {
                    throw new DomainException('Tipe kamar yang dipilih tidak valid atau tidak sesuai dengan hotel terkait.');
                }

                $itemIn = Carbon::parse($itemData['check_in'] ?? $checkIn);
                $itemOut = Carbon::parse($itemData['check_out'] ?? $checkOut);
                $nights = isset($itemData['number_of_nights']) && (int) $itemData['number_of_nights'] > 0
                    ? (int) $itemData['number_of_nights']
                    : max(1, (int) $itemIn->diffInDays($itemOut));

                $qty = (int) ($itemData['room_quantity'] ?? 0);
                if ($qty <= 0 || $nights <= 0) {
                    throw new DomainException('Jumlah kamar dan jumlah malam harus lebih dari nol.');
                }

                $roomNights = $qty * $nights;
                $purchaseRate = round((float) ($itemData['purchase_rate_per_night_sar'] ?? 0), 2);
                $sellingRate = round((float) ($itemData['selling_rate_per_night_sar'] ?? 0), 2);

                if ($purchaseRate < 0 || $sellingRate < 0) {
                    throw new DomainException('Harga kamar tidak boleh bernilai negatif.');
                }

                // Server-authoritative decimal-safe calculation (ignores any client-submitted subtotal)
                $costSar = round($roomNights * $purchaseRate, 2);
                $sellSar = round($roomNights * $sellingRate, 2);
                $commSar = round((float) ($itemData['commission_amount_sar'] ?? 0), 2);

                $totalRooms += $qty;
                $totalPurchaseSar = round($totalPurchaseSar + $costSar, 2);
                $totalSellingSar = round($totalSellingSar + $sellSar, 2);
                $totalCommissionSar = round($totalCommissionSar + $commSar, 2);

                HotelReservationItem::create([
                    'reservation_id' => $reservation->id,
                    'hotel_id' => $hotelId,
                    'room_type_id' => $roomTypeId,
                    'check_in' => $itemIn->toDateString(),
                    'check_out' => $itemOut->toDateString(),
                    'number_of_nights' => $nights,
                    'room_quantity' => $qty,
                    'room_nights' => $roomNights,
                    'purchase_rate_per_night_sar' => $purchaseRate,
                    'selling_rate_per_night_sar' => $sellingRate,
                    'subtotal_cost_sar' => $costSar,
                    'subtotal_selling_sar' => $sellSar,
                    'commission_amount_sar' => $commSar,
                    'notes' => $itemData['notes'] ?? null,
                ]);
            }

            $grossProfitSar = 0.0;
            if ($reservation->business_model === 'reseller' || $reservation->business_model === 'allotment') {
                $grossProfitSar = round($totalSellingSar - $totalPurchaseSar, 2);
            } elseif ($reservation->business_model === 'commission') {
                $grossProfitSar = $totalCommissionSar;
            }

            $sellingIdr = round($totalSellingSar * $rateSnapshot, 2);
            $purchaseIdr = round($totalPurchaseSar * $rateSnapshot, 2);
            $grossProfitIdr = round($grossProfitSar * $rateSnapshot, 2);

            $reservation->update([
                'total_rooms' => $totalRooms,
                'total_purchase_cost_sar' => $totalPurchaseSar,
                'total_selling_price_sar' => $totalSellingSar,
                'commission_earned_sar' => $totalCommissionSar,
                'gross_profit_sar' => $grossProfitSar,
                'total_selling_price_idr' => $sellingIdr,
                'total_purchase_cost_idr' => $purchaseIdr,
                'gross_profit_idr' => $grossProfitIdr,
            ]);

            return $reservation->load(['customer', 'items.hotel', 'items.roomType']);
        });
    }

    /**
     * Cancel a reservation with audit history.
     */
    public function cancelReservation(HotelReservation $reservation, string $reason): HotelReservation
    {
        return DB::transaction(function () use ($reservation, $reason) {
            $reservation->update([
                'status' => 'cancelled',
                'internal_notes' => ($reservation->internal_notes ? $reservation->internal_notes . "\n" : '') . "Dibatalkan: {$reason}",
            ]);

            if ($reservation->invoice) {
                $reservation->invoice->update(['status' => 'batal']);
            }

            return $reservation;
        });
    }
}
