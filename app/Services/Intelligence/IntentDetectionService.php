<?php

namespace App\Services\Intelligence;

class IntentDetectionService
{
    /**
     * Detect user intent, active personality mode (personal vs business),
     * topic for contextual follow-ups, and whether business database context is needed.
     *
     * @return array{
     *   mode: string,
     *   intent: string,
     *   topic: string,
     *   needs_business_context: bool,
     *   is_follow_up: bool
     * }
     */
    public function detect(string $prompt, string $requestedMode = 'auto', ?string $lastTopic = null): array
    {
        $lower = mb_strtolower(trim($prompt));
        $isFollowUp = $this->isFollowUpPrompt($lower);

        $businessKeywords = [
            'al ghifari', 'alghifari', 'perusahaan', 'bisnis', 'omzet', 'pendapatan', 'revenue',
            'keuangan', 'finansial', 'kas', 'cash flow', 'arus kas', 'laba', 'rugi', 'margin',
            'profit', 'piutang', 'tagihan', 'invoice', 'pembayaran', 'bayar', 'pengeluaran',
            'biaya', 'expense', 'jamaah', 'jemaah', 'pendaftaran', 'registrasi', 'paket',
            'kloter', 'keberangkatan', 'departure', 'maskapai', 'visa', 'paspor', 'ktp',
            'hotel', 'kamar', 'room', 'kurs', 'sar', 'idr', 'riyal', 'fx', 'selisih kurs',
            'allotment', 'komisi', 'reseller', 'stok', 'perlengkapan', 'logistik', 'koper',
            'inventaris', 'alert', 'peringatan', 'briefing', 'laporan', 'report', 'eksekutif',
            'haji', 'umrah', 'umroh', 'crm', 'follow up', 'follow-up', 'kayan', 'syahadah',
        ];

        $hasBusinessKeyword = $this->containsAny($lower, $businessKeywords);

        // Determine mode
        if ($requestedMode === 'personal') {
            $mode = 'personal';
        } elseif ($requestedMode === 'business') {
            $mode = 'business';
        } else {
            // Auto mode: business if business keywords found or if follow-up to a business topic
            if ($hasBusinessKeyword) {
                $mode = 'business';
            } elseif ($isFollowUp && $lastTopic && str_starts_with($lastTopic, 'business:')) {
                $mode = 'business';
            } else {
                $mode = 'personal';
            }
        }

        // Personal Mode Intents (either explicit manual 'personal' or auto-detected without business keywords)
        if ($mode === 'personal' && ($requestedMode === 'personal' || !$hasBusinessKeyword)) {
            $intent = $this->detectPersonalIntent($lower);
            $topic = $isFollowUp && $lastTopic ? $lastTopic : 'personal:' . $intent;

            return [
                'mode' => 'personal',
                'intent' => $intent,
                'topic' => $topic,
                'needs_business_context' => false,
                'is_follow_up' => $isFollowUp,
            ];
        }

        // Business Mode Intents
        $intent = $this->detectBusinessIntent($lower);
        if ($isFollowUp && $intent === 'business_general' && $lastTopic && str_starts_with($lastTopic, 'business:')) {
            $intent = substr($lastTopic, strlen('business:'));
        }

        return [
            'mode' => 'business',
            'intent' => $intent,
            'topic' => 'business:' . $intent,
            'needs_business_context' => true,
            'is_follow_up' => $isFollowUp,
        ];
    }

    protected function detectBusinessIntent(string $lower): string
    {
        if ($this->containsAny($lower, ['laporan', 'report', 'rekap', 'buatkan laporan'])) {
            return 'report_generation';
        }
        if ($this->containsAny($lower, ['briefing', 'ringkasan hari ini', 'prioritas', 'executive', 'mingguan', 'bulanan'])) {
            return 'executive_briefing';
        }
        if ($this->containsAny($lower, ['hotel', 'kamar', 'room', 'kurs', 'sar', 'riyal', 'fx', 'allotment', 'kayan'])) {
            return 'hotel_intelligence';
        }
        if ($this->containsAny($lower, ['mengapa', 'kenapa', 'penyebab', 'arus kas', 'cash flow', 'likuiditas', 'margin', 'laba', 'rugi', 'piutang', 'tagih', 'invoice', 'pengeluaran', 'biaya', 'keuangan', 'finansial', 'uang', 'bayar'])) {
            return 'financial_reasoning';
        }
        if ($this->containsAny($lower, ['berangkat', 'kloter', 'jadwal', 'departure', 'kuota', 'kesiapan', 'pesawat', 'maskapai'])) {
            return 'departure_operations';
        }
        if ($this->containsAny($lower, ['jamaah', 'jemaah', 'daftar', 'peserta', 'registrasi', 'crm'])) {
            return 'jamaah_crm';
        }
        if ($this->containsAny($lower, ['stok', 'logistik', 'perlengkapan', 'barang', 'koper', 'inventaris'])) {
            return 'equipment_logistics';
        }
        if ($this->containsAny($lower, ['alert', 'peringatan', 'risiko', 'anomali', 'masalah'])) {
            return 'alert_monitoring';
        }

        return 'business_general';
    }

    protected function detectPersonalIntent(string $lower): string
    {
        if ($this->containsAny($lower, ['halo', 'hai', 'hi', 'assalamualaikum', 'selamat pagi', 'selamat siang', 'selamat sore', 'selamat malam', 'pagi', 'malam', 'lagi ngapain', 'apa kabar'])) {
            return 'casual_greeting';
        }
        if ($this->containsAny($lower, ['capek', 'lelah', 'stres', 'sedih', 'senang', 'curhat', 'pusing', 'bosan', 'ngantuk'])) {
            return 'emotional_companion';
        }
        if ($this->containsAny($lower, ['film', 'musik', 'lagu', 'buku', 'game', 'hobi', 'nonton', 'humor', 'jokes', 'lucu', 'hiburan'])) {
            return 'entertainment_hobby';
        }
        if ($this->containsAny($lower, ['jadwal', 'to-do', 'todo', 'rencana', 'kegiatan', 'prioritas', 'produktif', 'besok', 'ingatkan', 'reminder'])) {
            return 'productivity_planning';
        }
        if ($this->containsAny($lower, ['ide', 'brainstorm', 'tulis', 'buatkan pesan', 'draft email', 'email', 'belajar', 'jelaskan'])) {
            return 'creative_writing_learning';
        }

        return 'general_conversation';
    }

    protected function isFollowUpPrompt(string $lower): bool
    {
        $followUpMarkers = [
            'bagaimana dengan', 'kalau bulan lalu', 'dibandingkan bulan lalu', 'bulan lalu',
            'lalu bagaimana', 'kalau dari sisi', 'detailnya', 'jelaskan lebih', 'kenapa bisa',
            'mengapa demikian', 'lanjutkan', 'terus bagaimana', 'maksudnya', 'yang tadi',
            'itu bagaimana', 'berapa marginnya', 'siapa saja',
        ];

        return $this->containsAny($lower, $followUpMarkers);
    }

    protected function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
