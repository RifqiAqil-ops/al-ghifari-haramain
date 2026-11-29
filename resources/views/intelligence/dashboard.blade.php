@extends('layouts.app')

@section('title', 'Al Ghifari Intelligence System')

@section('content')
<div class="container-fluid py-3">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="h4 mb-1 fw-bold text-dark">
                <i class="bi bi-stars text-warning me-2"></i>Al Ghifari Intelligence System
            </h2>
            <p class="text-muted small mb-0">Pusat Kecerdasan Operasional, Analitik Prediktif, dan Otomasi Terintegrasi</p>
        </div>
        <div class="d-flex gap-2">
            <form action="{{ route('intelligence.alerts.scan') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-outline-success btn-sm">
                    <i class="bi bi-arrow-repeat me-1"></i> Pindai Indikator (Scan Now)
                </button>
            </form>
            @can('intelligence.chat')
            <a href="{{ route('intelligence.assistant.index') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-chat-dots-fill me-1"></i> Buka AI Assistant
            </a>
            @endcan
        </div>
    </div>

    <!-- Top KPI Cards -->
    <div class="row g-3 mb-4">
        <!-- Business Health Index -->
        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-muted small fw-semibold">Indeks Kesehatan Bisnis</span>
                        <span class="badge bg-{{ $businessHealthScore >= 75 ? 'success' : ($businessHealthScore >= 50 ? 'warning' : 'danger') }} rounded-pill">
                            {{ $businessHealthScore >= 75 ? 'Sangat Prima' : ($businessHealthScore >= 50 ? 'Cukup' : 'Perhatian') }}
                        </span>
                    </div>
                    <div class="d-flex align-items-baseline">
                        <h2 class="fw-bold mb-0 text-dark">{{ $businessHealthScore }}</h2>
                        <span class="text-muted ms-1">/100</span>
                    </div>
                    <div class="progress mt-2" style="height: 6px;">
                        <div class="progress-bar bg-success" style="width: {{ $businessHealthScore }}%"></div>
                    </div>
                    <small class="text-muted mt-2 d-block">Agregasi performa finansial & kesiapan kloter</small>
                </div>
            </div>
        </div>

        <!-- Financial Collection Rate -->
        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-muted small fw-semibold">Realisasi Kas Masuk</span>
                        <span class="badge bg-info rounded-pill">Koleksi Piutang</span>
                    </div>
                    <div class="d-flex align-items-baseline">
                        <h2 class="fw-bold mb-0 text-dark">{{ $financialHealth['collection_rate'] }}%</h2>
                    </div>
                    <small class="text-muted mt-2 d-block">
                        Paid: <strong>Rp {{ number_format($financialHealth['total_paid'], 0, ',', '.') }}</strong>
                    </small>
                    <small class="text-danger d-block">
                        Sisa Piutang: Rp {{ number_format($financialHealth['total_outstanding'], 0, ',', '.') }}
                    </small>
                </div>
            </div>
        </div>

        <!-- Active Departures -->
        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-muted small fw-semibold">Kloter Mendatang</span>
                        <span class="badge bg-primary rounded-pill">Operasional</span>
                    </div>
                    <div class="d-flex align-items-baseline">
                        <h2 class="fw-bold mb-0 text-dark">{{ $upcomingDeparturesCount }}</h2>
                        <span class="text-muted ms-1">Kloter</span>
                    </div>
                    <small class="text-muted mt-2 d-block">
                        Total Jamaah Aktif: <strong>{{ number_format($totalActiveJamaah, 0, ',', '.') }}</strong> orang
                    </small>
                    <a href="{{ route('intelligence.departures.index') }}" class="small text-decoration-none mt-1 d-inline-block">
                        Lihat Kesiapan Kloter <i class="bi bi-chevron-right"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Active Alerts -->
        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="text-muted small fw-semibold">Peringatan Cerdas</span>
                        @if($criticalCount > 0)
                        <span class="badge bg-danger rounded-pill">{{ $criticalCount }} Kritis</span>
                        @else
                        <span class="badge bg-success rounded-pill">Aman</span>
                        @endif
                    </div>
                    <div class="d-flex align-items-baseline">
                        <h2 class="fw-bold mb-0 text-dark">{{ $activeAlerts->count() }}</h2>
                        <span class="text-muted ms-1">Alert Aktif</span>
                    </div>
                    <small class="text-muted mt-2 d-block">
                        {{ $warningCount }} Peringatan Waspada
                    </small>
                    <a href="{{ route('intelligence.alerts.index') }}" class="small text-danger text-decoration-none mt-1 d-inline-block">
                        Buka Alert Center <i class="bi bi-chevron-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Executive Briefing 2.0: Daily, Weekly & Monthly + 3 Priorities -->
    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0 fw-bold fs-6">
                        <i class="bi bi-briefcase-fill text-success me-2"></i>Executive Briefing &amp; Konsolidasi 3 Lini Bisnis
                    </h5>
                    <ul class="nav nav-pills nav-fill small" id="briefingTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-daily" type="button">Harian</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-weekly" type="button">Mingguan</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-monthly" type="button">Bulanan</button>
                        </li>
                    </ul>
                </div>
                <div class="card-body tab-content pt-0">
                    <!-- Daily Tab -->
                    <div class="tab-pane fade show active" id="tab-daily">
                        @can('intelligence.financial')
                        <div class="row g-3 mb-3">
                            <div class="col-sm-4">
                                <div class="p-3 rounded-3 bg-light">
                                    <div class="small text-muted">Kas Masuk Hari Ini</div>
                                    <div class="fw-bold text-success">Rp {{ number_format($dailyBriefing['today_cash_in_idr'], 0, ',', '.') }}</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="p-3 rounded-3 bg-light">
                                    <div class="small text-muted">Pengeluaran Hari Ini</div>
                                    <div class="fw-bold text-danger">Rp {{ number_format($dailyBriefing['today_expense_idr'], 0, ',', '.') }}</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="p-3 rounded-3 bg-light">
                                    <div class="small text-muted">Kurs SAR/IDR ({{ strtoupper($dailyBriefing['exchange_rate']['status']) }})</div>
                                    <div class="fw-bold text-dark">Rp {{ number_format($dailyBriefing['exchange_rate']['rate'], 2, ',', '.') }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0" style="font-size: 12.5px;">
                                <thead class="table-light">
                                    <tr>
                                        <th>Lini Bisnis</th>
                                        <th class="text-end">Penjualan / Omzet (IDR)</th>
                                        <th class="text-end">Kas Masuk (IDR)</th>
                                        <th class="text-end">Piutang (IDR)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><strong>Haji &amp; Umrah</strong></td>
                                        <td class="text-end">Rp {{ number_format($dailyBriefing['consolidated']['haji_umrah']['sales_idr'], 0, ',', '.') }}</td>
                                        <td class="text-end text-success">Rp {{ number_format($dailyBriefing['consolidated']['haji_umrah']['cash_in_idr'], 0, ',', '.') }}</td>
                                        <td class="text-end text-danger">Rp {{ number_format($dailyBriefing['consolidated']['haji_umrah']['receivables_idr'], 0, ',', '.') }}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Hotel Management</strong> (SAR {{ number_format($dailyBriefing['consolidated']['hotel']['sales_sar'], 2, ',', '.') }})</td>
                                        <td class="text-end">Rp {{ number_format($dailyBriefing['consolidated']['hotel']['sales_idr'], 0, ',', '.') }}</td>
                                        <td class="text-end text-success">Rp {{ number_format($dailyBriefing['consolidated']['hotel']['cash_in_idr'], 0, ',', '.') }}</td>
                                        <td class="text-end text-danger">Rp {{ number_format($dailyBriefing['consolidated']['hotel']['receivables_idr'], 0, ',', '.') }}</td>
                                    </tr>
                                    <tr class="table-light fw-bold">
                                        <td>Total Konsolidasi</td>
                                        <td class="text-end">Rp {{ number_format($dailyBriefing['consolidated']['consolidated']['total_revenue_idr'], 0, ',', '.') }}</td>
                                        <td class="text-end text-success">Rp {{ number_format($dailyBriefing['consolidated']['consolidated']['total_cash_inflow_idr'], 0, ',', '.') }}</td>
                                        <td class="text-end text-danger">Rp {{ number_format($dailyBriefing['consolidated']['consolidated']['total_receivables_idr'], 0, ',', '.') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        @else
                        <div class="alert alert-light border small mb-0">
                            <i class="bi bi-lock me-1"></i> Ringkasan finansial konsolidasi hanya ditampilkan untuk role dengan izin <code>intelligence.financial</code>. Operasional aktif: <strong>{{ $dailyBriefing['active_jamaah'] }} jamaah</strong>, <strong>{{ $dailyBriefing['upcoming_departures'] }} kloter</strong>.
                        </div>
                        @endcan
                    </div>

                    <!-- Weekly Tab -->
                    <div class="tab-pane fade" id="tab-weekly">
                        <p class="small text-muted mb-2">Perbandingan <strong>{{ $weeklyReview['current_label'] }}</strong> vs <strong>{{ $weeklyReview['previous_label'] }}</strong> ({{ $weeklyReview['period_range'] }})</p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="p-3 border rounded-3">
                                    <div class="fw-bold small mb-1">Haji &amp; Umrah (IDR)</div>
                                    <div class="small">Kas Masuk Minggu Ini: <strong>Rp {{ number_format($weeklyReview['haji_umrah']['current_cash_in_idr'], 0, ',', '.') }}</strong></div>
                                    <div class="small text-muted">Minggu Lalu: Rp {{ number_format($weeklyReview['haji_umrah']['previous_cash_in_idr'], 0, ',', '.') }}</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 border rounded-3">
                                    <div class="fw-bold small mb-1">Bisnis Hotel (SAR)</div>
                                    <div class="small">Omzet Minggu Ini: <strong>SAR {{ number_format($weeklyReview['hotel']['current_sales_sar'], 2, ',', '.') }}</strong></div>
                                    <div class="small text-muted">Minggu Lalu: SAR {{ number_format($weeklyReview['hotel']['previous_sales_sar'], 2, ',', '.') }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Monthly Tab -->
                    <div class="tab-pane fade" id="tab-monthly">
                        <p class="small text-muted mb-2">Perbandingan <strong>{{ $monthlyReview['current_label'] }}</strong> vs <strong>{{ $monthlyReview['previous_label'] }}</strong> ({{ $monthlyReview['period_range'] }})</p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="p-3 border rounded-3">
                                    <div class="fw-bold small mb-1">Haji &amp; Umrah (IDR)</div>
                                    <div class="small">Kas Masuk Bulan Ini: <strong>Rp {{ number_format($monthlyReview['haji_umrah']['current_cash_in_idr'], 0, ',', '.') }}</strong></div>
                                    <div class="small text-muted">Bulan Lalu: Rp {{ number_format($monthlyReview['haji_umrah']['previous_cash_in_idr'], 0, ',', '.') }}</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 border rounded-3">
                                    <div class="fw-bold small mb-1">Bisnis Hotel (SAR)</div>
                                    <div class="small">Omzet Bulan Ini: <strong>SAR {{ number_format($monthlyReview['hotel']['current_sales_sar'], 2, ',', '.') }}</strong></div>
                                    <div class="small text-muted">Bulan Lalu: SAR {{ number_format($monthlyReview['hotel']['previous_sales_sar'], 2, ',', '.') }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0 fw-bold fs-6">
                        <i class="bi bi-list-check text-warning me-2"></i>3 Prioritas Manajemen
                    </h5>
                    @if($pendingProposalsCount > 0)
                    <a href="{{ route('intelligence.automation.index') }}" class="badge bg-warning text-dark text-decoration-none">
                        {{ $pendingProposalsCount }} Approval
                    </a>
                    @endif
                </div>
                <div class="card-body pt-0">
                    @foreach($dailyBriefing['priorities'] as $idx => $prio)
                    <div class="p-3 rounded-3 bg-light mb-2 border-start border-3 border-{{ $prio['level'] === 'high' ? 'danger' : ($prio['level'] === 'medium' ? 'warning' : 'success') }}">
                        <div class="fw-bold small text-dark">{{ $idx + 1 }}. {{ $prio['title'] }}</div>
                        <div class="text-muted" style="font-size: 12px;">{{ $prio['detail'] }}</div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- Main Section: Alert Center & Departures Readiness -->
    <div class="row g-4 mb-4">
        <!-- Alert Center Feed -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0 fw-bold fs-6">
                        <i class="bi bi-bell-fill text-danger me-2"></i>Peringatan Prioritas (Smart Alert Center)
                    </h5>
                    <a href="{{ route('intelligence.alerts.index') }}" class="btn btn-light btn-sm text-muted">
                        Lihat Semua ({{ $activeAlerts->count() }})
                    </a>
                </div>
                <div class="card-body p-0">
                    @if($activeAlerts->isEmpty())
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-shield-check text-success display-6 mb-2"></i>
                        <p class="mb-0">Tidak ada peringatan kritis atau kendala operasional yang terdeteksi saat ini.</p>
                    </div>
                    @else
                    <div class="list-group list-group-flush">
                        @foreach($activeAlerts as $alert)
                        <div class="list-group-item p-3 border-light">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="badge bg-{{ $alert->level === 'critical' ? 'danger' : ($alert->level === 'warning' ? 'warning text-dark' : 'info') }} me-1">
                                        {{ strtoupper($alert->level) }}
                                    </span>
                                    <span class="badge bg-light text-secondary border me-2">{{ ucfirst($alert->category) }}</span>
                                    <h6 class="mb-1 fw-bold text-dark mt-1">{{ $alert->title }}</h6>
                                    <p class="mb-1 text-muted small">{{ $alert->summary }}</p>
                                </div>
                                <div class="text-end">
                                    @if($alert->action_url)
                                    <a href="{{ $alert->action_url }}" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 11px;">
                                        {{ $alert->action_text ?? 'Detail' }}
                                    </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Upcoming Departures Readiness -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0 fw-bold fs-6">
                        <i class="bi bi-airplane-engines text-primary me-2"></i>Kesiapan Kloter Terdekat
                    </h5>
                    <a href="{{ route('intelligence.departures.index') }}" class="btn btn-light btn-sm text-muted">
                        Semua Kloter
                    </a>
                </div>
                <div class="card-body p-0">
                    @if(empty($upcomingReadiness))
                    <div class="p-4 text-center text-muted">
                        <p class="mb-0">Belum ada data keberangkatan aktif.</p>
                    </div>
                    @else
                    <div class="list-group list-group-flush">
                        @foreach(array_slice($upcomingReadiness, 0, 4) as $kloter)
                        <div class="list-group-item p-3 border-light">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div>
                                    <span class="fw-bold text-dark">Kloter {{ $kloter['code'] }}</span>
                                    <span class="text-muted small">({{ \Carbon\Carbon::parse($kloter['departure_date'])->format('d M Y') }})</span>
                                </div>
                                <span class="badge bg-{{ $kloter['badge'] }}">
                                    {{ $kloter['readiness_score'] }}%
                                </span>
                            </div>
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar bg-{{ $kloter['badge'] }}" style="width: {{ $kloter['readiness_score'] }}%"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted mt-1" style="font-size: 11px;">
                                <span>Terisi: {{ $kloter['total_registered'] }}/{{ $kloter['quota'] }} seat</span>
                                <span>{{ $kloter['days_to_departure'] }} hari lagi</span>
                            </div>
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Navigation Modules -->
    <div class="row g-3">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 h-100 hover-shadow transition">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-circle">
                        <i class="bi bi-graph-up-arrow fs-4"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold">Smart Financial</h6>
                        <small class="text-muted">Anomali & Arus Kas</small>
                    </div>
                </div>
                <a href="{{ route('intelligence.financial.index') }}" class="stretched-link"></a>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 h-100 hover-shadow transition">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-success bg-opacity-10 text-success p-3 rounded-circle">
                        <i class="bi bi-clock-history fs-4"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold">Predictive Analytics</h6>
                        <small class="text-muted">Proyeksi Okupansi & Stok</small>
                    </div>
                </div>
                <a href="{{ route('intelligence.predictive.index') }}" class="stretched-link"></a>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 h-100 hover-shadow transition">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-warning bg-opacity-10 text-warning p-3 rounded-circle">
                        <i class="bi bi-file-earmark-check fs-4"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold">Document OCR</h6>
                        <small class="text-muted">Ekstraksi KTP & Paspor</small>
                    </div>
                </div>
                <a href="{{ route('intelligence.documents.index') }}" class="stretched-link"></a>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 h-100 hover-shadow transition">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-info bg-opacity-10 text-info p-3 rounded-circle">
                        <i class="bi bi-clipboard2-data fs-4"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold">Executive Reports</h6>
                        <small class="text-muted">Laporan Analitis Bisnis</small>
                    </div>
                </div>
                <a href="{{ route('intelligence.reports.index') }}" class="stretched-link"></a>
            </div>
        </div>
    </div>
</div>
@endsection
