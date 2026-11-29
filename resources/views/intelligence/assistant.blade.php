@extends('layouts.app')

@section('title', 'Al Ghifari Intelligence 2.0 - AI Workspace')

@section('content')
<div class="container-fluid py-3">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h2 class="h4 mb-1 fw-bold text-dark">
                <i class="bi bi-stars text-warning me-2"></i>Al Ghifari Intelligence 2.0
            </h2>
            <p class="text-muted small mb-0">
                AI Business Manager &amp; Personal Companion &bull;
                Mesin Aktif: <span class="badge bg-dark text-warning">{{ strtoupper($activeProvider) }}</span>
                @if($activeProvider === 'local_heuristic')
                    <span class="text-muted ms-1">(Fallback Lokal Deterministik)</span>
                @else
                    <span class="text-success ms-1">(Generatif Aktif)</span>
                @endif
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <!-- Mode Switcher -->
            <div class="btn-group btn-group-sm" role="group" aria-label="Mode AI">
                <input type="radio" class="btn-check" name="ai_mode_selector" id="mode-auto" value="auto" {{ ($preference->default_mode ?? 'auto') === 'auto' ? 'checked' : '' }}>
                <label class="btn btn-outline-secondary" for="mode-auto"><i class="bi bi-magic me-1"></i>Auto</label>

                <input type="radio" class="btn-check" name="ai_mode_selector" id="mode-business" value="business" {{ ($preference->default_mode ?? 'auto') === 'business' ? 'checked' : '' }}>
                <label class="btn btn-outline-success" for="mode-business"><i class="bi bi-briefcase me-1"></i>Business Mode</label>

                <input type="radio" class="btn-check" name="ai_mode_selector" id="mode-personal" value="personal" {{ ($preference->default_mode ?? 'auto') === 'personal' ? 'checked' : '' }}>
                <label class="btn btn-outline-primary" for="mode-personal"><i class="bi bi-cup-hot me-1"></i>Personal Mode</label>
            </div>

            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#preferencesModal">
                <i class="bi bi-sliders"></i> Preferensi
            </button>
            <button id="btn-new-chat" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle me-1"></i> Percakapan Baru
            </button>
        </div>
    </div>

    <div class="row g-3">
        <!-- Sidebar: History & Daily Briefing Mini Card -->
        <div class="col-md-3">
            <div class="card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-0 py-2 d-flex justify-content-between align-items-center">
                    <span class="small fw-bold text-muted">Riwayat Percakapan</span>
                    @if($activeConversation)
                    <form action="{{ route('intelligence.assistant.clear', $activeConversation) }}" method="POST" onsubmit="return confirm('Bersihkan isi pesan percakapan ini?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-link btn-sm text-danger p-0 text-decoration-none" style="font-size: 11px;">
                            <i class="bi bi-trash"></i> Bersihkan
                        </button>
                    </form>
                    @endif
                </div>
                <div class="list-group list-group-flush overflow-auto" style="max-height: 360px;">
                    @forelse($conversations as $conv)
                    <a href="{{ route('intelligence.assistant.index', ['c' => $conv->id]) }}" class="list-group-item list-group-item-action {{ $activeConversation && $activeConversation->id === $conv->id ? 'active bg-primary text-white border-primary' : '' }} py-2 px-3">
                        <div class="text-truncate small fw-semibold">{{ $conv->title }}</div>
                        <div class="d-flex justify-content-between" style="font-size: 10px; opacity: 0.8;">
                            <span>{{ strtoupper($conv->mode ?? 'auto') }}</span>
                            <span>{{ ($conv->last_activity_at ?? $conv->created_at)->diffForHumans() }}</span>
                        </div>
                    </a>
                    @empty
                    <div class="p-3 text-center text-muted small">Belum ada riwayat.</div>
                    @endforelse
                </div>
            </div>

            <!-- Daily Briefing Mini Widget -->
            <div class="card border-0 shadow-sm rounded-3 bg-white border-start border-4 border-success">
                <div class="card-body p-3">
                    <div class="small fw-bold text-success mb-1"><i class="bi bi-sun me-1"></i>Ringkasan Hari Ini</div>
                    <div class="small text-muted mb-2">{{ $dailyBriefing['date'] }}</div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Jamaah Aktif:</span>
                        <strong>{{ $dailyBriefing['active_jamaah'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Kurs SAR/IDR:</span>
                        <strong>Rp {{ number_format($dailyBriefing['exchange_rate']['rate'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="d-flex justify-content-between small">
                        <span>Alert Kritis:</span>
                        <strong class="text-{{ $dailyBriefing['critical_alerts_count'] > 0 ? 'danger' : 'success' }}">{{ $dailyBriefing['critical_alerts_count'] }}</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chat Workspace -->
        <div class="col-md-9">
            <div class="card border-0 shadow-sm rounded-3 d-flex flex-column" style="height: 680px;">
                <!-- Messages Box -->
                <div id="chat-messages" class="card-body p-4 overflow-auto flex-grow-1" style="background-color: #f8fafc;">
                    @if(!$activeConversation || $activeConversation->messages->isEmpty())
                    <div class="text-center py-4">
                        <div class="bg-primary bg-opacity-10 text-primary p-4 rounded-circle d-inline-block mb-3">
                            <i class="bi bi-robot fs-1"></i>
                        </div>
                        <h5 class="fw-bold text-dark">Al Ghifari Intelligence 2.0 Workspace</h5>
                        <p class="text-muted small mx-auto" style="max-width: 540px;">
                            Satu asisten cerdas dengan dua kepribadian: <strong>Business Mode</strong> untuk analisis operasional &amp; keuangan Al Ghifari Haramain, serta <strong>Personal Mode</strong> untuk obrolan santai dan asisten produktivitas pribadi.
                        </p>

                        <div class="mt-4">
                            <div class="small fw-bold text-success mb-2"><i class="bi bi-briefcase me-1"></i> Business Mode</div>
                            <div class="d-flex flex-wrap justify-content-center gap-2 mb-3">
                                <button class="btn btn-outline-success btn-sm prompt-pill" data-mode="business" data-prompt="Analisis kondisi perusahaan saat ini.">
                                    Analisis kondisi perusahaan
                                </button>
                                <button class="btn btn-outline-success btn-sm prompt-pill" data-mode="business" data-prompt="Bagaimana performa bisnis hotel dan kurs SAR/IDR?">
                                    Performa bisnis hotel
                                </button>
                                <button class="btn btn-outline-success btn-sm prompt-pill" data-mode="business" data-prompt="Mengapa pengeluaran lebih tinggi daripada penerimaan?">
                                    Analisis arus kas &amp; biaya
                                </button>
                                <button class="btn btn-outline-success btn-sm prompt-pill" data-mode="business" data-prompt="Apa prioritas manajemen hari ini?">
                                    Prioritas manajemen hari ini
                                </button>
                            </div>

                            <div class="small fw-bold text-primary mb-2"><i class="bi bi-cup-hot me-1"></i> Personal Mode</div>
                            <div class="d-flex flex-wrap justify-content-center gap-2">
                                <button class="btn btn-outline-primary btn-sm prompt-pill" data-mode="personal" data-prompt="Halo, lagi ngapain? Temani saya ngobrol sebentar.">
                                    Temani saya ngobrol
                                </button>
                                <button class="btn btn-outline-primary btn-sm prompt-pill" data-mode="personal" data-prompt="Bantu saya menyusun to-do list dan jadwal kegiatan besok pagi.">
                                    Bantu susun kegiatan
                                </button>
                                <button class="btn btn-outline-primary btn-sm prompt-pill" data-mode="personal" data-prompt="Rekomendasi film buat malam ini dong.">
                                    Rekomendasi film malam ini
                                </button>
                            </div>
                        </div>
                    </div>
                    @else
                    @foreach($activeConversation->messages as $msg)
                    <div class="d-flex mb-3 {{ $msg->role === 'user' ? 'justify-content-end' : 'justify-content-start' }}">
                        <div class="card border-0 shadow-sm {{ $msg->role === 'user' ? 'bg-primary text-white' : 'bg-white text-dark' }}" style="max-width: 82%; border-radius: 14px;">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center mb-1 gap-2">
                                    <i class="bi {{ $msg->role === 'user' ? 'bi-person-fill' : 'bi-stars text-warning' }}"></i>
                                    <span class="fw-bold small">{{ $msg->role === 'user' ? 'Anda' : 'Al Ghifari Intelligence' }}</span>
                                    @if($msg->role === 'assistant')
                                        <span class="badge bg-light text-dark border" style="font-size: 10px;">{{ strtoupper($msg->mode ?? 'business') }}</span>
                                        <span class="badge bg-light text-secondary border" style="font-size: 10px;">{{ strtoupper($msg->provider) }}</span>
                                    @endif
                                    <span class="ms-auto" style="font-size: 10px; opacity: 0.7;">{{ $msg->created_at->format('H:i') }}</span>
                                </div>
                                <div class="message-content" style="white-space: pre-wrap; font-size: 13.5px; line-height: 1.5;">{!! nl2br(e($msg->content)) !!}</div>

                                @if($msg->role === 'assistant')
                                <div class="mt-2 pt-2 border-top border-light d-flex flex-wrap align-items-center justify-content-between gap-2" style="font-size: 11px;">
                                    <div>
                                        @if(!empty($msg->grounding_data['sources']))
                                            <span class="badge bg-light text-dark border">Sumber: {{ implode(', ', $msg->grounding_data['sources']) }}</span>
                                        @elseif(($msg->mode ?? '') === 'personal')
                                            <span class="badge bg-light text-primary border">Personal Companion</span>
                                        @else
                                            <span class="badge bg-light text-secondary border">{{ $msg->grounding_data['engine'] ?? $msg->provider }}</span>
                                        @endif
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-light py-0 px-2 btn-copy-msg" data-text="{{ $msg->content }}" title="Salin">
                                            <i class="bi bi-clipboard"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light py-0 px-2 btn-feedback-msg {{ $msg->feedback === 'helpful' ? 'text-success fw-bold' : '' }}" data-id="{{ $msg->id }}" data-feedback="helpful" title="Membantu">
                                            <i class="bi bi-hand-thumbs-up"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light py-0 px-2 btn-feedback-msg {{ $msg->feedback === 'unhelpful' ? 'text-danger fw-bold' : '' }}" data-id="{{ $msg->id }}" data-feedback="unhelpful" title="Kurang Tepat">
                                            <i class="bi bi-hand-thumbs-down"></i>
                                        </button>
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                    @endif
                </div>

                <!-- Input Footer -->
                <div class="card-footer bg-white border-0 p-3">
                    <form id="chat-form" class="d-flex gap-2">
                        @csrf
                        <input type="hidden" name="conversation_id" id="conversation_id" value="{{ $activeConversation?->id }}">
                        <input type="text" id="user-input" class="form-control" placeholder="Tanyakan kondisi bisnis, hotel SAR/IDR, atau ngobrol santai..." autocomplete="off" required>
                        <button type="submit" id="btn-submit" class="btn btn-primary px-4">
                            <i class="bi bi-send-fill"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Preferensi AI Companion -->
<div class="modal fade" id="preferencesModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('intelligence.assistant.preferences') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Preferensi AI Assistant &amp; Companion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Mode Default</label>
                        <select name="default_mode" class="form-select">
                            <option value="auto" {{ ($preference->default_mode ?? 'auto') === 'auto' ? 'selected' : '' }}>Auto (Deteksi Otomatis)</option>
                            <option value="business" {{ ($preference->default_mode ?? '') === 'business' ? 'selected' : '' }}>Business Mode</option>
                            <option value="personal" {{ ($preference->default_mode ?? '') === 'personal' ? 'selected' : '' }}>Personal Mode</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Bahasa</label>
                            <select name="preferred_language" class="form-select">
                                <option value="id" {{ ($preference->preferred_language ?? 'id') === 'id' ? 'selected' : '' }}>Indonesia</option>
                                <option value="en" {{ ($preference->preferred_language ?? '') === 'en' ? 'selected' : '' }}>English</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Gaya Bahasa</label>
                            <select name="conversation_tone" class="form-select">
                                <option value="balanced" {{ ($preference->conversation_tone ?? 'balanced') === 'balanced' ? 'selected' : '' }}>Seimbang</option>
                                <option value="formal" {{ ($preference->conversation_tone ?? '') === 'formal' ? 'selected' : '' }}>Formal</option>
                                <option value="casual" {{ ($preference->conversation_tone ?? '') === 'casual' ? 'selected' : '' }}>Santai</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Panjang Respon</label>
                            <select name="response_length" class="form-select">
                                <option value="concise" {{ ($preference->response_length ?? '') === 'concise' ? 'selected' : '' }}>Ringkas</option>
                                <option value="balanced" {{ ($preference->response_length ?? 'balanced') === 'balanced' ? 'selected' : '' }}>Sedang</option>
                                <option value="detailed" {{ ($preference->response_length ?? '') === 'detailed' ? 'selected' : '' }}>Detail</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Instruksi Tambahan (Opsional)</label>
                        <textarea name="custom_instructions" class="form-control" rows="2" maxlength="300" placeholder="Misal: Selalu sertakan ringkasan 1 kalimat di awal...">{{ $preference->custom_instructions ?? '' }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-primary">Simpan Preferensi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chatForm = document.getElementById('chat-form');
    const userInput = document.getElementById('user-input');
    const chatMessages = document.getElementById('chat-messages');
    const convIdInput = document.getElementById('conversation_id');
    const btnNewChat = document.getElementById('btn-new-chat');

    function getSelectedMode() {
        const checked = document.querySelector('input[name="ai_mode_selector"]:checked');
        return checked ? checked.value : 'auto';
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    chatMessages.scrollTop = chatMessages.scrollHeight;

    document.querySelectorAll('.prompt-pill').forEach(btn => {
        btn.addEventListener('click', function () {
            if (this.dataset.mode) {
                const radio = document.getElementById('mode-' + this.dataset.mode);
                if (radio) radio.checked = true;
            }
            userInput.value = this.dataset.prompt;
            chatForm.dispatchEvent(new Event('submit'));
        });
    });

    document.querySelectorAll('.btn-copy-msg').forEach(btn => {
        btn.addEventListener('click', function () {
            navigator.clipboard?.writeText(this.dataset.text || '');
            this.innerHTML = '<i class="bi bi-check2 text-success"></i>';
        });
    });

    document.querySelectorAll('.btn-feedback-msg').forEach(btn => {
        btn.addEventListener('click', function () {
            const msgId = this.dataset.id;
            const feedback = this.dataset.feedback;
            fetch(`{{ url('intelligence/assistant/messages') }}/${msgId}/feedback`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ feedback })
            }).then(() => {
                this.classList.add(feedback === 'helpful' ? 'text-success' : 'text-danger', 'fw-bold');
            });
        });
    });

    btnNewChat.addEventListener('click', function () {
        fetch('{{ route("intelligence.assistant.new") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ mode: getSelectedMode() })
        })
        .then(res => res.json())
        .then(data => {
            if (data.redirect) window.location.href = data.redirect;
        });
    });

    chatForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const msg = userInput.value.trim();
        if (!msg) return;

        const userHtml = `
            <div class="d-flex mb-3 justify-content-end">
                <div class="card border-0 shadow-sm bg-primary text-white" style="max-width: 82%; border-radius: 14px;">
                    <div class="card-body p-3">
                        <div class="d-flex align-items-center mb-1 gap-2">
                            <i class="bi bi-person-fill"></i>
                            <span class="fw-bold small">Anda</span>
                            <span class="ms-auto" style="font-size: 10px; opacity: 0.7;">Baru saja</span>
                        </div>
                        <div style="white-space: pre-wrap; font-size: 13.5px;">${escapeHtml(msg)}</div>
                    </div>
                </div>
            </div>
        `;
        chatMessages.insertAdjacentHTML('beforeend', userHtml);
        userInput.value = '';
        chatMessages.scrollTop = chatMessages.scrollHeight;

        const loadingId = 'loading-' + Date.now();
        chatMessages.insertAdjacentHTML('beforeend', `
            <div id="${loadingId}" class="d-flex mb-3 justify-content-start">
                <div class="card border-0 shadow-sm bg-white text-dark" style="max-width: 82%; border-radius: 14px;">
                    <div class="card-body p-3 d-flex align-items-center gap-2">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <span class="text-muted small">Al Ghifari Intelligence sedang memproses...</span>
                    </div>
                </div>
            </div>
        `);
        chatMessages.scrollTop = chatMessages.scrollHeight;

        fetch('{{ route("intelligence.assistant.chat") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                message: msg,
                conversation_id: convIdInput.value || null,
                mode: getSelectedMode()
            })
        })
        .then(res => res.json())
        .then(data => {
            document.getElementById(loadingId)?.remove();
            if (data.success) {
                if (!convIdInput.value && data.conversation_id) {
                    convIdInput.value = data.conversation_id;
                }
                const formattedReply = escapeHtml(data.reply).replace(/\n/g, '<br>');
                const sourceLabel = (data.grounding && data.grounding.sources)
                    ? 'Sumber: ' + data.grounding.sources.join(', ')
                    : ((data.mode === 'personal') ? 'Personal Companion' : (data.provider || 'local_heuristic'));
                chatMessages.insertAdjacentHTML('beforeend', `
                    <div class="d-flex mb-3 justify-content-start">
                        <div class="card border-0 shadow-sm bg-white text-dark" style="max-width: 82%; border-radius: 14px;">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center mb-1 gap-2">
                                    <i class="bi bi-stars text-warning"></i>
                                    <span class="fw-bold small">Al Ghifari Intelligence</span>
                                    <span class="badge bg-light text-dark border" style="font-size: 10px;">${(data.mode || 'business').toUpperCase()}</span>
                                    <span class="badge bg-light text-secondary border" style="font-size: 10px;">${(data.provider || '').toUpperCase()}</span>
                                    <span class="ms-auto text-muted" style="font-size: 10px;">Baru saja</span>
                                </div>
                                <div style="font-size: 13.5px; line-height: 1.5;">${formattedReply}</div>
                                <div class="mt-2 pt-2 border-top border-light" style="font-size: 11px;">
                                    <span class="badge bg-light text-secondary border">${escapeHtml(sourceLabel)}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                `);
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }
        })
        .catch(() => {
            document.getElementById(loadingId)?.remove();
            alert('Gagal menghubungi AI Service.');
        });
    });
});
</script>
@endsection
