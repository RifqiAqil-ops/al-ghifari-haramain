<?php

namespace App\Services\Hotel;

use App\Models\HotelInvoice;
use App\Models\HotelPayment;
use DomainException;
use Illuminate\Support\Facades\DB;

class HotelPaymentService
{
    protected ExchangeRateService $fxService;

    public function __construct(ExchangeRateService $fxService)
    {
        $this->fxService = $fxService;
    }

    /**
     * Record mixed-currency payment (SAR or IDR), calculate equivalence, and record FX gain/loss.
     *
     * @throws DomainException
     */
    public function recordPayment(HotelInvoice $invoice, array $data): HotelPayment
    {
        return DB::transaction(function () use ($invoice, $data) {
            /** @var HotelInvoice $lockedInvoice */
            $lockedInvoice = HotelInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($lockedInvoice->status === 'batal') {
                throw new DomainException('Pembayaran tidak dapat dicatat karena invoice sudah dibatalkan.');
            }

            if ($lockedInvoice->status === 'lunas' || (float) $lockedInvoice->remaining_amount_sar <= 0.05) {
                throw new DomainException('Invoice ini sudah lunas dan tidak memiliki sisa tagihan.');
            }

            $paymentCurrency = strtoupper((string) ($data['payment_currency'] ?? 'SAR'));
            $paymentAmount = round((float) $data['payment_amount'], 2);

            if ($paymentAmount <= 0) {
                throw new DomainException('Nominal pembayaran harus lebih besar dari 0.');
            }

            // Determine conversion rate used for payment
            if (!empty($data['payment_exchange_rate'])) {
                $paymentRate = (float) $data['payment_exchange_rate'];
            } else {
                $latest = $this->fxService->getLatestRate('SAR', 'IDR');
                $paymentRate = (float) $latest['rate'];
            }

            if ($paymentRate <= 0) {
                throw new DomainException('Kurs konversi pembayaran harus lebih besar dari 0.');
            }

            $invoiceSnapshotRate = (float) $lockedInvoice->exchange_rate_snapshot;

            // Calculate Equivalence in both currencies & FX difference
            if ($paymentCurrency === 'SAR') {
                $equivalentSar = $paymentAmount;
                $equivalentIdr = round($paymentAmount * $paymentRate, 2);

                // FX difference between payment day rate vs invoice snapshot rate
                $expectedIdrAtInvoiceRate = round($paymentAmount * $invoiceSnapshotRate, 2);
                $fxGainLossIdr = round($equivalentIdr - $expectedIdrAtInvoiceRate, 2);
            } else { // IDR payment
                $equivalentIdr = $paymentAmount;
                $equivalentSar = round($paymentAmount / $paymentRate, 2);

                // FX difference between actual IDR paid vs expected IDR at invoice snapshot rate
                $expectedIdrAtInvoiceRate = round($equivalentSar * $invoiceSnapshotRate, 2);
                $fxGainLossIdr = round($paymentAmount - $expectedIdrAtInvoiceRate, 2);
            }

            $currentRemainingSar = (float) $lockedInvoice->remaining_amount_sar;
            // Reject overpayment explicitly (allow 0.05 SAR rounding tolerance)
            if ($equivalentSar > ($currentRemainingSar + 0.05)) {
                throw new DomainException(
                    'Nominal pembayaran (ekuivalen SAR ' . number_format($equivalentSar, 2, ',', '.') .
                    ') melebihi sisa tagihan (SAR ' . number_format($currentRemainingSar, 2, ',', '.') . ').'
                );
            }

            // Snap equivalentSar to exact remaining if within rounding tolerance for full settlement
            if (abs($currentRemainingSar - $equivalentSar) <= 0.05) {
                $equivalentSar = $currentRemainingSar;
            }

            $nextSeq = ((int) HotelPayment::withTrashed()->max('id')) + 1;
            $paymentNumber = 'PAY-HTL-' . date('Ym') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            while (HotelPayment::withTrashed()->where('payment_number', $paymentNumber)->exists()) {
                $nextSeq++;
                $paymentNumber = 'PAY-HTL-' . date('Ym') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            }

            $payment = HotelPayment::create([
                'payment_number' => $paymentNumber,
                'invoice_id' => $lockedInvoice->id,
                'customer_id' => $lockedInvoice->customer_id,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'payment_currency' => $paymentCurrency,
                'payment_amount' => $paymentAmount,
                'payment_exchange_rate' => $paymentRate,
                'equivalent_amount_sar' => $equivalentSar,
                'equivalent_amount_idr' => $equivalentIdr,
                'fx_gain_loss_idr' => $fxGainLossIdr,
                'payment_type' => $data['payment_type'] ?? 'dp',
                'payment_method' => $data['payment_method'] ?? 'transfer',
                'bank_name' => $data['bank_name'] ?? null,
                'sender_name' => $data['sender_name'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'proof_file' => $data['proof_file'] ?? null,
                'status' => 'valid',
                'notes' => $data['notes'] ?? null,
                'recorded_by' => auth()->id(),
            ]);

            // Recalculate accumulated valid payments directly from database to prevent double counting
            $accumulatedPaidSar = round((float) HotelPayment::where('invoice_id', $lockedInvoice->id)
                ->where('status', 'valid')
                ->sum('equivalent_amount_sar'), 2);

            $accumulatedPaidIdr = round((float) HotelPayment::where('invoice_id', $lockedInvoice->id)
                ->where('status', 'valid')
                ->sum('equivalent_amount_idr'), 2);

            $totalSar = (float) $lockedInvoice->total_amount_sar;
            $newRemainingSar = max(0.0, round($totalSar - $accumulatedPaidSar, 2));

            if ($newRemainingSar <= 0.05) {
                $status = 'lunas';
                $newRemainingSar = 0.0;
                $newRemainingIdr = 0.0;
            } else {
                $status = 'sebagian';
                $newRemainingIdr = round($newRemainingSar * $invoiceSnapshotRate, 2);
            }

            $lockedInvoice->update([
                'paid_amount_sar' => $accumulatedPaidSar,
                'remaining_amount_sar' => $newRemainingSar,
                'paid_amount_idr' => $accumulatedPaidIdr,
                'remaining_amount_idr' => $newRemainingIdr,
                'status' => $status,
            ]);

            // Sync reservation payment status
            if ($lockedInvoice->reservation) {
                $lockedInvoice->reservation->update([
                    'payment_status' => $status === 'lunas' ? 'lunas' : 'sebagian',
                    'status' => $status === 'lunas' ? 'confirmed' : 'partially_paid',
                ]);
            }

            return $payment;
        });
    }
}
