<?php

namespace App\Http\Controllers\Intelligence;

use App\Http\Controllers\Controller;
use App\Models\AiActionProposal;
use App\Models\AutomationLog;
use App\Models\AutomationRule;
use App\Services\Intelligence\AutomationEngineService;
use App\Services\Intelligence\ControlledExecutionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AutomationEngineController extends Controller
{
    public function __construct(
        protected AutomationEngineService $automationService,
        protected ControlledExecutionService $executionService
    ) {
    }

    public function index(): View
    {
        $rules = AutomationRule::withCount('logs')->latest()->get();
        $recentLogs = AutomationLog::with(['rule', 'executor'])->latest()->paginate(20);
        $proposals = AiActionProposal::with(['requester', 'approver'])->latest()->take(20)->get();

        return view('intelligence.automation', compact('rules', 'recentLogs', 'proposals'));
    }

    public function toggle(AutomationRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => !$rule->is_active]);

        $status = $rule->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('toast_success', "Aturan otomasi '{$rule->name}' berhasil {$status}.");
    }

    public function runRule(AutomationRule $rule): RedirectResponse
    {
        $user = Auth::user();
        $result = $this->automationService->executeRule($rule, 'manual', $user);

        if ($result['status'] === 'success') {
            return back()->with('toast_success', "Aturan '{$rule->name}' berhasil dieksekusi secara manual.");
        }

        return back()->with('toast_warning', "Eksekusi selesai dengan status: {$result['status']}.");
    }

    public function generateProposals(): RedirectResponse
    {
        $count = $this->executionService->generatePendingProposals(Auth::user());
        return back()->with('toast_success', "{$count} proposal tindakan baru disiapkan untuk persetujuan manajemen.");
    }

    public function approveProposal(Request $request, AiActionProposal $proposal): RedirectResponse
    {
        $this->executionService->approveProposal($proposal, Auth::user(), $request->input('decision_note'));
        return back()->with('toast_success', "Proposal '{$proposal->title}' disetujui dan dicatat di Audit Log.");
    }

    public function rejectProposal(Request $request, AiActionProposal $proposal): RedirectResponse
    {
        $this->executionService->rejectProposal($proposal, Auth::user(), $request->input('decision_note'));
        return back()->with('toast_info', "Proposal '{$proposal->title}' ditolak dan dicatat di Audit Log.");
    }
}
