@extends('layouts.app')

@section('title', 'Buat Reservasi Hotel')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="{{ route('hotel.reservations.index') }}" class="btn btn-sm btn-outline-secondary mb-2">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Reservasi
            </a>
            <h4 class="fw-bold mb-0 text-dark"><i class="bi bi-calendar-plus text-primary me-2"></i>Formulir Reservasi &amp; Invoice Hotel</h4>
            <p class="text-muted small mb-0">Mendukung banyak tipe kamar dalam satu reservasi dan invoice (contoh: Quad, Queen, Triple, Double)</p>
        </div>
        <div class="badge bg-light text-dark border p-2">
            Kurs Acuan: <strong>1 SAR = Rp {{ number_format($liveRate['rate'], 2, ',', '.') }}</strong>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Periksa kembali isian formulir:</div>
            <ul class="mb-0 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form action="{{ route('hotel.reservations.store') }}" method="POST" id="reservationForm">
        @csrf
        <div class="row g-4">
            <!-- Left Column: Master Info -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white border-bottom py-3">
                        <h6 class="fw-bold mb-0 text-dark">Data Pelanggan &amp; Bisnis</h6>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Pelanggan / Travel Agent <span class="text-danger">*</span></label>
                            <select name="customer_id" class="form-select" required>
                                <option value="">-- Pilih Pelanggan --</option>
                                @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ old('customer_id') == $c->id ? 'selected' : '' }}>{{ $c->name }} ({{ $c->company_name }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Model Bisnis <span class="text-danger">*</span></label>
                            <select name="business_model" class="form-select" required>
                                <option value="reseller" {{ old('business_model', 'reseller') === 'reseller' ? 'selected' : '' }}>Reseller (Beli &amp; Jual Kembali)</option>
                                <option value="commission" {{ old('business_model') === 'commission' ? 'selected' : '' }}>Komisi / Agen Keagenan</option>
                                <option value="allotment" {{ old('business_model') === 'allotment' ? 'selected' : '' }}>Allotment (Kontrak Kuota Kamar)</option>
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Tgl Check-in <span class="text-danger">*</span></label>
                                <input type="date" name="check_in_date" id="check_in_date" class="form-control" value="{{ old('check_in_date', date('Y-m-d')) }}" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Tgl Check-out <span class="text-danger">*</span></label>
                                <input type="date" name="check_out_date" id="check_out_date" class="form-control" value="{{ old('check_out_date', date('Y-m-d', strtotime('+5 days'))) }}" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">No Referensi / Konfirmasi Hotel</label>
                            <input type="text" name="confirmation_reference" class="form-control" value="{{ old('confirmation_reference') }}" placeholder="Contoh: CONF-MAK-9921">
                        </div>

                        <div class="mb-3 form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="generate_invoice" id="genInvoice" value="1" checked>
                            <label class="form-check-label small fw-semibold" for="genInvoice">Terbitkan Invoice Otomatis</label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Dynamic Multi-Room Items -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0 text-dark">Rincian Tipe Kamar &amp; Tarif</h6>
                        <button type="button" id="btnAddRoomRow" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-plus-circle me-1"></i> + Tambah Tipe Kamar
                        </button>
                    </div>
                    <div class="card-body">
                        <div id="roomItemsContainer"></div>

                        <!-- Live Summary Box -->
                        <div class="p-3 rounded-3 bg-light border mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small text-muted">Total Kamar:</span>
                                <strong id="summaryTotalRooms">0 Kamar</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small text-muted">Total Tagihan (SAR):</span>
                                <strong class="fs-5 text-dark" id="summaryTotalSar">SAR 0,00</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small text-muted">Estimasi Ekuivalen IDR (Kurs Rp {{ number_format($liveRate['rate'], 2, ',', '.') }}):</span>
                                <strong class="text-primary" id="summaryTotalIdr">Rp 0</strong>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-check-lg me-1"></i> Simpan Reservasi &amp; Hitung Keuangan
                            </button>
                        </div>
                    </div>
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
            'category' => $h->category,
            'room_types' => $h->roomTypes->map(fn ($rt) => [
                'id' => $rt->id,
                'name' => $rt->name,
                'purchase' => (float) $rt->default_purchase_rate,
                'selling' => (float) $rt->default_selling_rate,
            ])->values(),
        ];
    })->values();
@endphp

<script>
document.addEventListener('DOMContentLoaded', function () {
    const hotelsData = @json($hotelsJson);
    const fxRate = {{ (float) $liveRate['rate'] }};
    const container = document.getElementById('roomItemsContainer');
    const btnAdd = document.getElementById('btnAddRoomRow');
    const checkInInput = document.getElementById('check_in_date');
    const checkOutInput = document.getElementById('check_out_date');

    let rowIndex = 0;

    function calcDefaultNights() {
        const d1 = new Date(checkInInput.value);
        const d2 = new Date(checkOutInput.value);
        if (!isNaN(d1) && !isNaN(d2) && d2 > d1) {
            return Math.max(1, Math.round((d2 - d1) / (1000 * 60 * 60 * 24)));
        }
        return 1;
    }

    function formatId(num, decimals = 2) {
        return Number(num || 0).toLocaleString('id-ID', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    }

    function populateRoomTypes(hotelSelect, roomSelect, selectedRoomId = null) {
        const hotelId = parseInt(hotelSelect.value, 10);
        const hotel = hotelsData.find(h => h.id === hotelId);
        roomSelect.innerHTML = '';

        if (!hotel || hotel.room_types.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Tidak ada tipe kamar --';
            roomSelect.appendChild(opt);
            return;
        }

        hotel.room_types.forEach(rt => {
            const opt = document.createElement('option');
            opt.value = rt.id;
            opt.dataset.purchase = rt.purchase;
            opt.dataset.selling = rt.selling;
            opt.textContent = `${rt.name} (Std: SAR ${formatId(rt.selling, 2)})`;
            if (selectedRoomId && parseInt(selectedRoomId, 10) === rt.id) {
                opt.selected = true;
            }
            roomSelect.appendChild(opt);
        });
    }

    function recalculateTotals() {
        let totalRooms = 0;
        let totalSar = 0;

        container.querySelectorAll('.room-item-row').forEach(row => {
            const qty = parseInt(row.querySelector('.input-qty').value, 10) || 0;
            const nights = parseInt(row.querySelector('.input-nights').value, 10) || 0;
            const price = parseFloat(row.querySelector('.input-selling').value) || 0;
            const subtotal = Math.round(qty * nights * price * 100) / 100;

            row.querySelector('.row-subtotal-display').textContent = 'SAR ' + formatId(subtotal, 2);
            totalRooms += qty;
            totalSar = Math.round((totalSar + subtotal) * 100) / 100;
        });

        const totalIdr = Math.round(totalSar * fxRate);
        document.getElementById('summaryTotalRooms').textContent = totalRooms + ' Kamar';
        document.getElementById('summaryTotalSar').textContent = 'SAR ' + formatId(totalSar, 2);
        document.getElementById('summaryTotalIdr').textContent = 'Rp ' + formatId(totalIdr, 0);

        const rows = container.querySelectorAll('.room-item-row');
        rows.forEach(r => {
            const delBtn = r.querySelector('.btn-remove-row');
            delBtn.disabled = rows.length <= 1;
        });
    }

    function addRoomRow(initial = null) {
        const idx = rowIndex++;
        const defaultNights = initial?.nights || calcDefaultNights();

        const wrapper = document.createElement('div');
        wrapper.className = 'room-item-row p-3 border rounded-3 bg-light mb-3';

        const hotelOptions = hotelsData.map(h =>
            `<option value="${h.id}" ${(initial?.hotel_id == h.id) ? 'selected' : ''}>${h.name} (${h.city})</option>`
        ).join('');

        wrapper.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge bg-secondary row-label">Tipe Kamar</span>
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 btn-remove-row" title="Hapus Baris">
                    <i class="bi bi-trash"></i> Hapus
                </button>
            </div>
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Hotel <span class="text-danger">*</span></label>
                    <select name="items[${idx}][hotel_id]" class="form-select form-select-sm select-hotel" required>
                        ${hotelOptions}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Tipe Kamar <span class="text-danger">*</span></label>
                    <select name="items[${idx}][room_type_id]" class="form-select form-select-sm select-room-type" required></select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Jml Kamar <span class="text-danger">*</span></label>
                    <input type="number" name="items[${idx}][room_quantity]" class="form-control form-control-sm input-qty" value="${initial?.qty || 1}" min="1" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Jml Malam <span class="text-danger">*</span></label>
                    <input type="number" name="items[${idx}][number_of_nights]" class="form-control form-control-sm input-nights" value="${defaultNights}" min="1" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Tarif Modal (SAR)</label>
                    <input type="number" step="0.01" min="0" name="items[${idx}][purchase_rate_per_night_sar]" class="form-control form-control-sm input-purchase" value="${initial?.purchase ?? ''}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Harga/Kamar (SAR) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="items[${idx}][selling_rate_per_night_sar]" class="form-control form-control-sm input-selling" value="${initial?.selling ?? ''}" required>
                </div>
            </div>
            <div class="text-end mt-2 small">
                <span class="text-muted">Subtotal Baris:</span>
                <strong class="text-dark row-subtotal-display">SAR 0,00</strong>
            </div>
        `;

        container.appendChild(wrapper);

        const hotelSel = wrapper.querySelector('.select-hotel');
        const roomSel = wrapper.querySelector('.select-room-type');
        const purchaseInp = wrapper.querySelector('.input-purchase');
        const sellingInp = wrapper.querySelector('.input-selling');

        populateRoomTypes(hotelSel, roomSel, initial?.room_type_id);

        if (!initial) {
            const selOpt = roomSel.options[roomSel.selectedIndex];
            if (selOpt) {
                purchaseInp.value = selOpt.dataset.purchase || '0.00';
                sellingInp.value = selOpt.dataset.selling || '0.00';
            }
        }

        hotelSel.addEventListener('change', function () {
            populateRoomTypes(hotelSel, roomSel);
            const selOpt = roomSel.options[roomSel.selectedIndex];
            if (selOpt) {
                purchaseInp.value = selOpt.dataset.purchase || '0.00';
                sellingInp.value = selOpt.dataset.selling || '0.00';
            }
            recalculateTotals();
        });

        roomSel.addEventListener('change', function () {
            const selOpt = roomSel.options[roomSel.selectedIndex];
            if (selOpt) {
                purchaseInp.value = selOpt.dataset.purchase || '0.00';
                sellingInp.value = selOpt.dataset.selling || '0.00';
            }
            recalculateTotals();
        });

        wrapper.querySelectorAll('.input-qty, .input-nights, .input-selling').forEach(inp => {
            inp.addEventListener('input', recalculateTotals);
        });

        wrapper.querySelector('.btn-remove-row').addEventListener('click', function () {
            if (container.querySelectorAll('.room-item-row').length > 1) {
                wrapper.remove();
                recalculateTotals();
            }
        });

        recalculateTotals();
    }

    btnAdd.addEventListener('click', () => addRoomRow());

    checkInInput.addEventListener('change', function () {
        const nights = calcDefaultNights();
        container.querySelectorAll('.input-nights').forEach(inp => inp.value = nights);
        recalculateTotals();
    });
    checkOutInput.addEventListener('change', function () {
        const nights = calcDefaultNights();
        container.querySelectorAll('.input-nights').forEach(inp => inp.value = nights);
        recalculateTotals();
    });

    const oldItems = @json(old('items'));
    if (Array.isArray(oldItems) && oldItems.length > 0) {
        oldItems.forEach(item => addRoomRow({
            hotel_id: item.hotel_id,
            room_type_id: item.room_type_id,
            qty: item.room_quantity,
            nights: item.number_of_nights,
            purchase: item.purchase_rate_per_night_sar,
            selling: item.selling_rate_per_night_sar,
        }));
    } else {
        addRoomRow();
    }
});
</script>
@endsection
