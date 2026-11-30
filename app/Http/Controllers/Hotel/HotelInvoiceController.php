<?php

namespace App\Http\Controllers\Hotel;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\HotelInvoice;
use App\Models\HotelRoomType;
use App\Services\Hotel\ExchangeRateService;
use App\Services\Hotel\HotelInvoiceService;
use App\Services\Hotel\HotelPaymentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HotelInvoiceController extends Controller
{
    protected HotelInvoiceService $invoiceService;
    protected HotelPaymentService $paymentService;
    protected ExchangeRateService $fxService;

    public function __construct(
        HotelInvoiceService $invoiceService,
        HotelPaymentService $paymentService,
        ExchangeRateService $fxService
    ) {
        $this->invoiceService = $invoiceService;
        $this->paymentService = $paymentService;
        $this->fxService = $fxService;
    }

    public function index(Request $request): View
    {
        $query = HotelInvoice::with(['customer', 'reservation', 'items']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }

        $invoices = $query->latest('invoice_date')->paginate(10);

        return view('hotel.invoices.index', compact('invoices'));
    }

    public function show(HotelInvoice $invoice): View
    {
        $invoice->load(['customer', 'reservation.items.hotel', 'reservation.items.roomType', 'items.roomType', 'payments']);
        $liveRate = $this->fxService->getLatestRate('SAR', 'IDR');

        return view('hotel.invoices.show', compact('invoice', 'liveRate'));
    }

    public function edit(HotelInvoice $invoice): View|RedirectResponse
    {
        if ($invoice->status === 'batal') {
            return redirect()->route('hotel.invoices.show', $invoice)
                ->with('toast_danger', 'Invoice yang sudah dibatalkan tidak dapat diedit.');
        }

        $invoice->load(['customer', 'reservation', 'items.roomType', 'payments']);
        $hotels = Hotel::with(['roomTypes' => fn ($q) => $q->where('is_active', true)])
            ->where('is_active', true)
            ->orderBy('city')
            ->orderBy('name')
            ->get();

        return view('hotel.invoices.edit', compact('invoice', 'hotels'));
    }

    public function update(Request $request, HotelInvoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'discount_amount' => 'nullable|numeric|min:0',
            'additional_charges' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.hotel_id' => 'required|exists:hotels,id',
            'items.*.room_type_id' => 'required|exists:hotel_room_types,id',
            'items.*.room_quantity' => 'required|integer|min:1',
            'items.*.number_of_nights' => 'required|integer|min:1',
            'items.*.rate_per_night_sar' => 'required|numeric|min:0',
            'items.*.check_in' => 'nullable|date',
            'items.*.check_out' => 'nullable|date',
        ]);

        foreach ($validated['items'] as $idx => $item) {
            $belongsToHotel = HotelRoomType::where('id', $item['room_type_id'])
                ->where('hotel_id', $item['hotel_id'])
                ->exists();
            if (!$belongsToHotel) {
                return back()
                    ->withInput()
                    ->withErrors(["items.{$idx}.room_type_id" => 'Tipe kamar tidak sesuai dengan hotel yang dipilih pada baris #' . ($idx + 1) . '.']);
            }
        }

        try {
            $this->invoiceService->updateInvoiceItems($invoice, $validated);
        } catch (DomainException $e) {
            return back()->withInput()->with('toast_danger', $e->getMessage());
        }

        return redirect()->route('hotel.invoices.show', $invoice)
            ->with('toast_success', 'Rincian tipe kamar & total invoice berhasil diperbarui.');
    }

    public function print(HotelInvoice $invoice): View
    {
        $invoice->load(['customer', 'items.roomType', 'payments', 'reservation']);
        return view('hotel.invoices.print', compact('invoice'));
    }

    public function storePayment(Request $request, HotelInvoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'payment_currency' => 'required|in:SAR,IDR',
            'payment_amount' => 'required|numeric|min:0.01',
            'payment_exchange_rate' => 'nullable|numeric|min:100',
            'payment_date' => 'required|date',
            'payment_type' => 'required|in:dp,cicilan,pelunasan',
            'payment_method' => 'required|string|max:50',
            'bank_name' => 'nullable|string|max:100',
            'sender_name' => 'nullable|string|max:100',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
        ]);

        try {
            $this->paymentService->recordPayment($invoice, $validated);
        } catch (DomainException $e) {
            return redirect()->route('hotel.invoices.show', $invoice)
                ->withInput()
                ->with('toast_danger', $e->getMessage());
        }

        return redirect()->route('hotel.invoices.show', $invoice)
            ->with('toast_success', 'Pembayaran berhasil dicatat. Sisa tagihan dan selisih kurs telah diperbarui otomatis.');
    }
}
