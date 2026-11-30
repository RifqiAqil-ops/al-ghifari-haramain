@extends('layouts.app')

@section('title', 'Edit Tipe Kamar Invoice - ' . $invoice->invoice_number)

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="{{ route('hotel.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-secondary mb-2">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Detail Invoice
            </a>
            <h4 class="fw-bold mb-0 text-dark">Edit Rincian Kamar: {{ $invoice->invoice_number }}</h4>
            <p class="text-muted small mb-0">
                Pelanggan: <strong>{{ $invoice->customer?->name }}</strong> &bull;
                Kurs Terkunci: <strong>1 SAR = Rp {{ number_format($invoice->exchange_rate_snapshot, 2, ',', '.') }}</strong>
            </p>
        </div>
        <button type="button" id="btnAddInvoiceRoom" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-circle me-1"></i> + Tambah Tipe Kamar
        </button>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Gagal memperbarui invoice:</div>
            <ul class="mb-0 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form action="{{ route('hotel.invoices.update', $invoice) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card border-0 shadow-sm rounded-3 mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0 text-dark">Daftar Tipe Kamar dalam Invoice</h6>
            </div>
            <div class="card-body">
                <div id="invoiceItemsContainer"></div>

                <div class="row g-3 mt-2 pt-3 border-top">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Diskon (SAR)</label>
                        <input type="number" step="0.01" min="0" name="discount_amount" id="discountAmount" class="form-control" value="{{ old('discount_amount', $invoice->discount_amount) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Biaya Tambahan (SAR)</label>
                        <input type="number" step="0.01" min="0" name="additional_charges" id="additionalCharges" class="form-control" value="{{ old('additional_charges', $invoice->additional_charges) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Catatan Invoice</label>
                        <input type="text" name="notes" class="form-control" value="{{ old('notes', $invoice->notes) }}">
                    </div>
                </div>

                <div class="p-3 rounded-3 bg-light border mt-3">
                    <div class="d-flex justify-content-between mb-1 small">
                        <span class="text-muted">Subtotal Kamar (SAR):</span>
                        <strong id="invSubtotalSar">SAR 0,00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted small">Total Tagihan Akhir (SAR):</span>
                        <strong class="fs-5 text-dark" id="invTotalSar">SAR 0,00</strong>
                    </div>
                    <div class="d-flex justify-content-between small">
                        <span class="text-muted">Total Ekuivalen IDR (Kurs Snapshot Tetap):</span>
                        <strong class="text-primary" id="invTotalIdr">Rp 0</strong>
                    </div>
                    @if($invoice->paid_amount_sar > 0)
                    <div class="d-flex justify-content-between small mt-1 pt-1 border-top text-success">
                        <span>Sudah Dibayar (Paid):</span>
                        <strong>SAR {{ number_format($invoice->paid_amount_sar, 2, ',', '.') }}</strong>
                    </div>
                    @endif
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('hotel.invoices.show', $invoice) }}" class="btn btn-light">Batal</a>
                    <button type="submit" class="btn btn-success px-4">
                        <i class="bi bi-save me-1"></i> Simpan Perubahan Invoice
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

@php
    $hotelsJson = $hotels->map(function ($h) {
        return [
            'id' => $h->id,
            'name' => $h->name,
            'city' => $h->city,
            'room_types' => $h->roomTypes->map(fn ($rt) => [
                'id' => $rt->id,
                'name' => $rt->name,
                'selling' => (float) $rt->default_selling_rate,
            ])->values(),
        ];
    })->values();

    $existingItemsJson = $invoice->items->map(function ($it) {
        return [
            'hotel_id' => $it->hotel_id,
            'room_type_id' => $it->room_type_id,
            'room_type_name' => $it->room_type_name,
            'room_quantity' => $it->room_quantity,
            'number_of_nights' => $it->number_of_nights,
            'rate_per_night_sar' => (float) $it->rate_per_night_sar,
            'check_in' => \Carbon\Carbon::parse($it->check_in)->format('Y-m-d'),
            'check_out' => \Carbon\Carbon::parse($it->check_out)->format('Y-m-d'),
        ];
    })->values();
@endphp

<script>
document.addEventListener('DOMContentLoaded', function () {
    const hotelsData = @json($hotelsJson);
    const existingItems = @json(old('items') ?? $existingItemsJson);
    const snapshotRate = {{ (float) $invoice->exchange_rate_snapshot }};
    const container = document.getElementById('invoiceItemsContainer');
    const btnAdd = document.getElementById('btnAddInvoiceRoom');
    const discountInp = document.getElementById('discountAmount');
    const chargesInp = document.getElementById('additionalCharges');

    let rowIndex = 0;

    function formatId(num, decimals = 2) {
        return Number(num || 0).toLocaleString('id-ID', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    }

    function populateRooms(hotelSel, roomSel, selectedId = null, fallbackName = null) {
        const hotelId = parseInt(hotelSel.value, 10);
        const hotel = hotelsData.find(h => h.id === hotelId);
        roomSel.innerHTML = '';

        if (!hotel || hotel.room_types.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = fallbackName || '-- Tidak ada tipe kamar --';
            roomSel.appendChild(opt);
            return;
        }

        let matched = false;
        hotel.room_types.forEach(rt => {
            const opt = document.createElement('option');
            opt.value = rt.id;
            opt.dataset.selling = rt.selling;
            opt.textContent = `${rt.name} (Std: SAR ${formatId(rt.selling, 2)})`;
            if ((selectedId && parseInt(selectedId, 10) === rt.id) || (!selectedId && fallbackName && rt.name === fallbackName)) {
                opt.selected = true;
                matched = true;
            }
            roomSel.appendChild(opt);
        });
        if (!matched && roomSel.options.length > 0) {
            roomSel.options[0].selected = true;
        }
    }

    function recalc() {
        let subtotalSar = 0;
        container.querySelectorAll('.inv-room-row').forEach(row => {
            const qty = parseInt(row.querySelector('.inp-qty').value, 10) || 0;
            const nights = parseInt(row.querySelector('.inp-nights').value, 10) || 0;
            const rate = parseFloat(row.querySelector('.inp-rate').value) || 0;
            const sub = Math.round(qty * nights * rate * 100) / 100;
            row.querySelector('.row-sub-display').textContent = 'SAR ' + formatId(sub, 2);
            subtotalSar = Math.round((subtotalSar + sub) * 100) / 100;
        });

        const disc = parseFloat(discountInp.value) || 0;
        const chg = parseFloat(chargesInp.value) || 0;
        const totalSar = Math.max(0, Math.round((subtotalSar - disc + chg) * 100) / 100);
        const totalIdr = Math.round(totalSar * snapshotRate);

        document.getElementById('invSubtotalSar').textContent = 'SAR ' + formatId(subtotalSar, 2);
        document.getElementById('invTotalSar').textContent = 'SAR ' + formatId(totalSar, 2);
        document.getElementById('invTotalIdr').textContent = 'Rp ' + formatId(totalIdr, 0);

        const rows = container.querySelectorAll('.inv-room-row');
        rows.forEach(r => r.querySelector('.btn-del-row').disabled = rows.length <= 1);
    }

    function addRow(item = null) {
        const idx = rowIndex++;
        const div = document.createElement('div');
        div.className = 'inv-room-row p-3 border rounded-3 bg-light mb-3';

        const hotelOptions = hotelsData.map(h =>
            `<option value="${h.id}" ${(item?.hotel_id == h.id) ? 'selected' : ''}>${h.name} (${h.city})</option>`
        ).join('');

        div.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge bg-secondary">Item Kamar</span>
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 btn-del-row">
                    <i class="bi bi-trash"></i> Hapus
                </button>
            </div>
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Hotel *</label>
                    <select name="items[${idx}][hotel_id]" class="form-select form-select-sm sel-hotel" required>${hotelOptions}</select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Tipe Kamar *</label>
                    <select name="items[${idx}][room_type_id]" class="form-select form-select-sm sel-room" required></select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-semibold">Kamar *</label>
                    <input type="number" name="items[${idx}][room_quantity]" class="form-control form-control-sm inp-qty" value="${item?.room_quantity || 1}" min="1" required>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-semibold">Malam *</label>
                    <input type="number" name="items[${idx}][number_of_nights]" class="form-control form-control-sm inp-nights" value="${item?.number_of_nights || 1}" min="1" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Harga/Mlm (SAR) *</label>
                    <input type="number" step="0.01" min="0" name="items[${idx}][rate_per_night_sar]" class="form-control form-control-sm inp-rate" value="${item?.rate_per_night_sar ?? ''}" required>
                </div>
            </div>
            <div class="text-end mt-2 small">
                <span class="text-muted">Subtotal:</span> <strong class="row-sub-display">SAR 0,00</strong>
            </div>
        `;
        container.appendChild(div);

        const hSel = div.querySelector('.sel-hotel');
        const rSel = div.querySelector('.sel-room');
        const rateInp = div.querySelector('.inp-rate');

        populateRooms(hSel, rSel, item?.room_type_id, item?.room_type_name);
        if (!item) {
            const opt = rSel.options[rSel.selectedIndex];
            if (opt) rateInp.value = opt.dataset.selling || '0.00';
        }

        hSel.addEventListener('change', function () {
            populateRooms(hSel, rSel);
            const opt = rSel.options[rSel.selectedIndex];
            if (opt) rateInp.value = opt.dataset.selling || '0.00';
            recalc();
        });
        rSel.addEventListener('change', function () {
            const opt = rSel.options[rSel.selectedIndex];
            if (opt) rateInp.value = opt.dataset.selling || '0.00';
            recalc();
        });
        div.querySelectorAll('.inp-qty, .inp-nights, .inp-rate').forEach(el => el.addEventListener('input', recalc));
        div.querySelector('.btn-del-row').addEventListener('click', function () {
            if (container.querySelectorAll('.inv-room-row').length > 1) {
                div.remove();
                recalc();
            }
        });
        recalc();
    }

    btnAdd.addEventListener('click', () => addRow());
    discountInp.addEventListener('input', recalc);
    chargesInp.addEventListener('input', recalc);

    if (Array.isArray(existingItems) && existingItems.length > 0) {
        existingItems.forEach(it => addRow(it));
    } else {
        addRow();
    }
});
</script>
@endsection
