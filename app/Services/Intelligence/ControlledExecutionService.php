<?php

namespace App\Services\Intelligence;

use App\Models\AiActionProposal;
use App\Models\HotelInvoice;
use App\Models\Invoice;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class ControlledExecutionService
{
    /**
     * Prepare safe operational action proposals without executing financial changes automatically.
     */
    public function generatePendingProposals(?User $requester = null): int
    {
        $created = 0;

        // 1. Propose reminders for overdue Haji/Umrah invoices
        $overdueInvoices = Invoice::with('registration.jamaah')
            ->whereIn('status', ['belum_bayar', 'sebagian'])
            ->where('remaining_amount', '>', 0)
            ->whereNotNull('due_date')
            ->where('due_date', '<', now()->toDateString())
            ->take(5)
            ->get();

        foreach ($overdueInvoices as $inv) {
            $exists = AiActionProposal::where('action_type', 'invoice_reminder')
                ->where('target_entity_type', Invoice::class)
                ->where('target_entity_id', $inv->id)
                ->where('status', 'pending_approval')
                ->exists();

            if (!$exists) {
                $jamaahName = $inv->registration?->jamaah?->name ?? 'Jamaah';
                AiActionProposal::create([
                    'user_id' => $requester?->id,
                    'action_type' => 'invoice_reminder',
                    'title' => "Draft Pengingat Tagihan {$inv->invoice_number}",
                    'description' => "Siapkan pengingat pembayaran untuk {$jamaahName} (Sisa: Rp " . number_format($inv->remaining_amount, 0, ',', '.') . "). Menunggu persetujuan sebelum pengiriman pesan.",
                    'target_entity_type' => Invoice::class,
                    'target_entity_id' => $inv->id,
                    'payload' => [
                        'invoice_number' => $inv->invoice_number,
                        'remaining_amount' => (float) $inv->remaining_amount,
                    ],
                    'risk_level' => 'medium',
                    'status' => 'pending_approval',
                ]);
                $created++;
            }
        }

        // 2. Propose follow-ups for unpaid Hotel invoices
        $unpaidHotelInvoices = HotelInvoice::with('customer')
            ->whereIn('status', ['issued', 'sebagian'])
            ->where('remaining_amount_sar', '>', 0)
            ->where('due_date', '<=', now()->addDays(3)->toDateString())
            ->take(5)
            ->get();

        foreach ($unpaidHotelInvoices as $hInv) {
            $exists = AiActionProposal::where('action_type', 'hotel_followup')
                ->where('target_entity_type', HotelInvoice::class)
                ->where('target_entity_id', $hInv->id)
                ->where('status', 'pending_approval')
                ->exists();

            if (!$exists) {
                $custName = $hInv->customer?->name ?? 'Pelanggan Hotel';
                AiActionProposal::create([
                    'user_id' => $requester?->id,
                    'action_type' => 'hotel_followup',
                    'title' => "Draft Follow-up Invoice Hotel {$hInv->invoice_number}",
                    'description' => "Rekomendasi penagihan untuk {$custName} sebesar SAR " . number_format($hInv->remaining_amount_sar, 2, ',', '.') . ". Memerlukan persetujuan admin/finance.",
                    'target_entity_type' => HotelInvoice::class,
                    'target_entity_id' => $hInv->id,
                    'payload' => [
                        'invoice_number' => $hInv->invoice_number,
                        'remaining_sar' => (float) $hInv->remaining_amount_sar,
                    ],
                    'risk_level' => 'medium',
                    'status' => 'pending_approval',
                ]);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Approve a proposal with mandatory human authorization and audit log.
     */
    public function approveProposal(AiActionProposal $proposal, User $approver, ?string $note = null): AiActionProposal
    {
        return DB::transaction(function () use ($proposal, $approver, $note) {
            $locked = AiActionProposal::whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_approval') {
                return $locked;
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'decision_note' => $note ?? 'Disetujui oleh manajemen untuk tindak lanjut.',
                'decided_at' => now(),
                'executed_at' => now(),
            ]);

            ActivityLogger::log(
                'AI_PROPOSAL_APPROVED',
                'Intelligence',
                "Proposal tindakan AI '{$locked->title}' disetujui oleh {$approver->name}."
            );

            return $locked;
        });
    }

    /**
     * Reject a proposal with audit log.
     */
    public function rejectProposal(AiActionProposal $proposal, User $approver, ?string $note = null): AiActionProposal
    {
        return DB::transaction(function () use ($proposal, $approver, $note) {
            $locked = AiActionProposal::whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_approval') {
                return $locked;
            }

            $locked->update([
                'status' => 'rejected',
                'approved_by' => $approver->id,
                'decision_note' => $note ?? 'Ditolak oleh manajemen.',
                'decided_at' => now(),
            ]);

            ActivityLogger::log(
                'AI_PROPOSAL_REJECTED',
                'Intelligence',
                "Proposal tindakan AI '{$locked->title}' ditolak oleh {$approver->name}."
            );

            return $locked;
        });
    }
}
