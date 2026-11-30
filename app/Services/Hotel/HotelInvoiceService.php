<?php

namespace App\Services\Hotel;

use App\Models\Hotel;
use App\Models\HotelAuditLog;
use App\Models\HotelInvoice;
use App\Models\HotelInvoiceItem;
use App\Models\HotelPayment;
use App\Models\HotelReservation;
use App\Models\HotelRoomType;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class HotelInvoiceService
{
    protected ExchangeRateService $fxService;

    public function __construct(ExchangeRateService $fxService)
    {
        $this->fxService = $fxService;
    }

    /**
     * Generate hotel invoice strictly modeled after standard Excel hotel invoice.
     * Preserves rate snapshot, subtotal SAR, room nights, room_type_id, and converted IDR.
     */
    public function createInvoiceFromReservation(HotelReservation $reservation, array $options = []): HotelInvoice
    {
        return DB::transaction(function () use ($reservation, $options) {
            $reservation->load(['customer', 'items.hotel', 'items.roomType']);

            $latestFx = $this->fxService->getLatestRate('SAR', 'IDR');
            $rateSnapshot = (float) ($options['exchange_rate'] ?? $reservation->exchange_rate_snapshot ?? $latestFx['rate']);
            $rateProvider = $latestFx['provider'] ?? 'ExchangeRate-API';

            $nextSeq = ((int) HotelInvoice::withTrashed()->max('id')) + 1;
            $invoiceNumber = $options['invoice_number'] ?? ('INV-HTL-' . date('Ym') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT));
            while (HotelInvoice::withTrashed()->where('invoice_number', $invoiceNumber)->exists()) {
                $nextSeq++;
                $invoiceNumber = 'INV-HTL-' . date('Ym') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            }

            $invoiceDate = $options['invoice_date'] ?? now()->toDateString();
            $dueDate = $options['due_date'] ?? Carbon::parse($invoiceDate)->addDays($reservation->customer?->payment_terms_days ?? 14)->toDateString();

            $subtotalSar = 0.0;
            $preparedItems = [];

            foreach ($reservation->items as $item) {
                $roomNights = (int) $item->room_quantity * (int) $item->number_of_nights;
                $ratePerNight = round((float) $item->selling_rate_per_night_sar, 2);
                $subSar = round($roomNights * $ratePerNight, 2);
                $subIdr = round($subSar * $rateSnapshot, 2);

                $subtotalSar = round($subtotalSar + $subSar, 2);

                $preparedItems[] = [
                    'hotel_id' => $item->hotel_id,
                    'room_type_id' => $item->room_type_id,
                    'hotel_name' => $item->hotel?->name ?? 'Hotel',
                    'room_type_name' => $item->roomType?->name ?? 'Standard Room',
                    'check_in' => $item->check_in,
                    'check_out' => $item->check_out,
                    'number_of_nights' => (int) $item->number_of_nights,
                    'room_quantity' => (int) $item->room_quantity,
                    'room_nights' => $roomNights,
                    'rate_per_night_sar' => $ratePerNight,
                    'subtotal_sar' => $subSar,
                    'subtotal_idr' => $subIdr,
                    'currency' => 'SAR',
                ];
            }

            $discountSar = round((float) ($options['discount_amount'] ?? 0), 2);
            $additionalChargesSar = round((float) ($options['additional_charges'] ?? 0), 2);

            $totalSar = max(0.0, round($subtotalSar - $discountSar + $additionalChargesSar, 2));
            $totalIdr = round($totalSar * $rateSnapshot, 2);

            $invoice = HotelInvoice::create([
                'invoice_number' => $invoiceNumber,
                'reservation_id' => $reservation->id,
                'customer_id' => $reservation->customer_id,
                'invoice_date' => $invoiceDate,
                'due_date' => $dueDate,
                'currency' => 'SAR',
                'subtotal_amount' => $subtotalSar,
                'discount_amount' => $discountSar,
                'additional_charges' => $additionalChargesSar,
                'total_amount_sar' => $totalSar,
                'exchange_rate_snapshot' => $rateSnapshot,
                'rate_provider_snapshot' => $rateProvider,
                'rate_timestamp_snapshot' => now(),
                'total_amount_idr' => $totalIdr,
                'paid_amount_sar' => 0,
                'remaining_amount_sar' => $totalSar,
                'paid_amount_idr' => 0,
                'remaining_amount_idr' => $totalIdr,
                'status' => 'issued',
                'payment_terms' => $options['payment_terms'] ?? "Pembayaran dapat dilakukan dalam SAR atau IDR sesuai kurs yang disepakati. Pelunasan maksimal H-14 sebelum check-in.",
                'notes' => $options['notes'] ?? $reservation->internal_notes,
                'created_by' => auth()->id(),
            ]);

            foreach ($preparedItems as $itemRow) {
                $invoice->items()->create($itemRow);
            }

            return $invoice->load(['items.roomType', 'customer', 'reservation']);
        });
    }

    /**
     * Update invoice room items dynamically while preserving historical exchange rate snapshot
     * and recalculating balances against valid accumulated payments.
     *
     * @throws DomainException
     */
    public function updateInvoiceItems(HotelInvoice $invoice, array $data): HotelInvoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            /** @var HotelInvoice $lockedInvoice */
            $lockedInvoice = HotelInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($lockedInvoice->status === 'batal') {
                throw new DomainException('Invoice yang sudah dibatalkan tidak dapat diubah.');
            }

            if (empty($data['items']) || !is_array($data['items'])) {
                throw new DomainException('Minimal satu baris tipe kamar harus tersedia pada invoice.');
            }

            // Preserve historical invoice exchange rate snapshot
            $rateSnapshot = (float) $lockedInvoice->exchange_rate_snapshot;
            $invoiceCurrency = $lockedInvoice->currency ?: 'SAR';

            $subtotalSar = 0.0;
            $newItemsPayload = [];

            foreach ($data['items'] as $row) {
                $hotelId = (int) ($row['hotel_id'] ?? 0);
                $roomTypeId = (int) ($row['room_type_id'] ?? 0);
                $qty = (int) ($row['room_quantity'] ?? 0);
                $nights = (int) ($row['number_of_nights'] ?? 0);
                $ratePerNight = round((float) ($row['rate_per_night_sar'] ?? -1), 2);

                if ($qty <= 0 || $nights <= 0) {
                    throw new DomainException('Jumlah kamar dan jumlah malam harus lebih dari nol.');
                }

                if ($ratePerNight < 0) {
                    throw new DomainException('Harga kamar tidak boleh negatif.');
                }

                $hotel = Hotel::find($hotelId);
                $roomType = HotelRoomType::where('id', $roomTypeId)->where('hotel_id', $hotelId)->first();

                if (!$hotel || !$roomType) {
                    throw new DomainException('Tipe kamar harus valid dan sesuai dengan hotel yang dipilih.');
                }

                $checkIn = $row['check_in'] ?? $lockedInvoice->reservation?->check_in_date ?? $lockedInvoice->invoice_date->toDateString();
                $checkOut = $row['check_out'] ?? Carbon::parse($checkIn)->addDays($nights)->toDateString();

                $roomNights = $qty * $nights;
                // Ignore any browser-supplied subtotal; calculate strictly on server
                $lineSubtotalSar = round($roomNights * $ratePerNight, 2);
                $lineSubtotalIdr = round($lineSubtotalSar * $rateSnapshot, 2);

                $subtotalSar = round($subtotalSar + $lineSubtotalSar, 2);

                $newItemsPayload[] = [
                    'hotel_id' => $hotel->id,
                    'room_type_id' => $roomType->id,
                    'hotel_name' => $hotel->name,
                    'room_type_name' => $roomType->name,
                    'check_in' => $checkIn,
                    'check_out' => $checkOut,
                    'number_of_nights' => $nights,
                    'room_quantity' => $qty,
                    'room_nights' => $roomNights,
                    'rate_per_night_sar' => $ratePerNight,
                    'subtotal_sar' => $lineSubtotalSar,
                    'subtotal_idr' => $lineSubtotalIdr,
                    'currency' => $invoiceCurrency,
                ];
            }

            $discountSar = round((float) ($data['discount_amount'] ?? $lockedInvoice->discount_amount ?? 0), 2);
            $additionalChargesSar = round((float) ($data['additional_charges'] ?? $lockedInvoice->additional_charges ?? 0), 2);

            if ($discountSar < 0 || $additionalChargesSar < 0) {
                throw new DomainException('Diskon dan biaya tambahan tidak boleh negatif.');
            }

            $newTotalSar = round($subtotalSar - $discountSar + $additionalChargesSar, 2);
            if ($newTotalSar <= 0) {
                throw new DomainException('Total invoice harus lebih besar dari nol.');
            }

            $accumulatedPaidSar = round((float) HotelPayment::where('invoice_id', $lockedInvoice->id)
                ->where('status', 'valid')
                ->sum('equivalent_amount_sar'), 2);

            $accumulatedPaidIdr = round((float) HotelPayment::where('invoice_id', $lockedInvoice->id)
                ->where('status', 'valid')
                ->sum('equivalent_amount_idr'), 2);

            if ($newTotalSar < ($accumulatedPaidSar - 0.05)) {
                throw new DomainException(
                    'Total invoice baru (SAR ' . number_format($newTotalSar, 2, ',', '.') .
                    ') tidak boleh lebih kecil dari total pembayaran yang sudah diterima (SAR ' .
                    number_format($accumulatedPaidSar, 2, ',', '.') . ').'
                );
            }

            $oldSummary = [
                'total_amount_sar' => (float) $lockedInvoice->total_amount_sar,
                'items_count' => $lockedInvoice->items()->count(),
            ];

            // Replace detail rows cleanly inside transaction
            $lockedInvoice->items()->delete();
            foreach ($newItemsPayload as $itemRow) {
                $lockedInvoice->items()->create($itemRow);
            }

            $newTotalIdr = round($newTotalSar * $rateSnapshot, 2);
            $newRemainingSar = max(0.0, round($newTotalSar - $accumulatedPaidSar, 2));

            if ($newRemainingSar <= 0.05 && $accumulatedPaidSar > 0) {
                $status = 'lunas';
                $newRemainingSar = 0.0;
                $newRemainingIdr = 0.0;
            } elseif ($accumulatedPaidSar > 0) {
                $status = 'sebagian';
                $newRemainingIdr = round($newRemainingSar * $rateSnapshot, 2);
            } else {
                $status = $lockedInvoice->status === 'draft' ? 'draft' : 'issued';
                $newRemainingIdr = $newTotalIdr;
            }

            $lockedInvoice->update([
                'subtotal_amount' => $subtotalSar,
                'discount_amount' => $discountSar,
                'additional_charges' => $additionalChargesSar,
                'total_amount_sar' => $newTotalSar,
                'total_amount_idr' => $newTotalIdr,
                'paid_amount_sar' => $accumulatedPaidSar,
                'remaining_amount_sar' => $newRemainingSar,
                'paid_amount_idr' => $accumulatedPaidIdr,
                'remaining_amount_idr' => $newRemainingIdr,
                'status' => $status,
                'notes' => $data['notes'] ?? $lockedInvoice->notes,
            ]);

            // Keep linked reservation totals in sync if present
            if ($lockedInvoice->reservation) {
                $lockedInvoice->reservation->update([
                    'total_rooms' => collect($newItemsPayload)->sum('room_quantity'),
                    'total_selling_price_sar' => $subtotalSar,
                    'total_selling_price_idr' => round($subtotalSar * $rateSnapshot, 2),
                    'payment_status' => $status === 'lunas' ? 'lunas' : ($accumulatedPaidSar > 0 ? 'sebagian' : 'belum_bayar'),
                ]);
            }

            HotelAuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'invoice_items_updated',
                'entity_type' => HotelInvoice::class,
                'entity_id' => $lockedInvoice->id,
                'description' => "Item kamar pada invoice {$lockedInvoice->invoice_number} diperbarui (" . count($newItemsPayload) . " tipe kamar, Total: SAR {$newTotalSar}).",
                'old_values' => $oldSummary,
                'new_values' => [
                    'total_amount_sar' => $newTotalSar,
                    'items_count' => count($newItemsPayload),
                ],
                'ip_address' => request()?->ip(),
            ]);

            return $lockedInvoice->load(['items.roomType', 'customer', 'reservation', 'payments']);
        });
    }

    /**
     * Recalculate draft invoice with latest available exchange rate.
     * Note: Issued invoices preserve historical snapshot.
     */
    public function recalculateDraftInvoice(HotelInvoice $invoice): HotelInvoice
    {
        if ($invoice->status !== 'draft') {
            throw new DomainException('Hanya invoice berstatus draft yang dapat dihitung ulang dengan kurs terbaru.');
        }

        $latestFx = $this->fxService->getLatestRate('SAR', 'IDR');
        $rate = (float) $latestFx['rate'];

        $totalSar = (float) $invoice->total_amount_sar;
        $totalIdr = round($totalSar * $rate, 2);

        $invoice->update([
            'exchange_rate_snapshot' => $rate,
            'rate_provider_snapshot' => $latestFx['provider'],
            'rate_timestamp_snapshot' => now(),
            'total_amount_idr' => $totalIdr,
            'remaining_amount_idr' => $totalIdr - $invoice->paid_amount_idr,
        ]);

        return $invoice;
    }
}
