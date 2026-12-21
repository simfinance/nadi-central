<?php

namespace App\Http\Controllers;

use App\Models\NadiAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AgentApprovalController extends Controller
{
    public function index(): View
    {
        $agents = NadiAgent::query()
            ->with('server')
            ->withCount('applications')
            ->where('installation_state', 'installed')
            ->orderByRaw("CASE WHEN status IN ('pending', 'registered') THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('pages.management.agent-approvals', compact('agents'));
    }

    public function approve(string $agent): RedirectResponse
    {
        $record = NadiAgent::query()
            ->whereKey($agent)
            ->where('installation_state', 'installed')
            ->firstOrFail();

        if (!in_array($record->status, ['pending', 'registered'], true))
        {
            return redirect()
                ->route('management.agent-approvals')
                ->with('error', 'Hanya Agent Core berstatus pending yang dapat disetujui.');
        }

        $record->update([
            'status' => 'approved',
        ]);

        return redirect()
            ->route('management.agent-approvals')
            ->with('success', 'Agent Core berhasil disetujui.');
    }

    public function reject(string $agent): RedirectResponse
    {
        $record = NadiAgent::query()
            ->whereKey($agent)
            ->where('installation_state', 'installed')
            ->firstOrFail();

        if (!in_array($record->status, ['pending', 'registered'], true))
        {
            return redirect()
                ->route('management.agent-approvals')
                ->with('error', 'Hanya Agent Core berstatus pending yang dapat ditolak.');
        }

        $record->update([
            'status' => 'rejected',
        ]);

        return redirect()
            ->route('management.agent-approvals')
            ->with('success', 'Registrasi Agent Core berhasil ditolak.');
    }

    public function suspend(string $agent): RedirectResponse
    {
        $record = NadiAgent::query()
            ->whereKey($agent)
            ->where('installation_state', 'installed')
            ->firstOrFail();

        if ($record->status !== 'approved')
        {
            return redirect()
                ->route('management.agent-approvals')
                ->with('error', 'Hanya Agent Core yang approved yang dapat ditangguhkan.');
        }

        $record->update([
            'status' => 'suspended',
        ]);

        return redirect()
            ->route('management.agent-approvals')
            ->with('success', 'Agent Core berhasil ditangguhkan.');
    }

    public function reactivate(string $agent): RedirectResponse
    {
        $record = NadiAgent::query()
            ->whereKey($agent)
            ->where('installation_state', 'installed')
            ->firstOrFail();

        if ($record->status !== 'suspended')
        {
            return redirect()
                ->route('management.agent-approvals')
                ->with('error', 'Hanya Agent Core yang suspended yang dapat diaktifkan kembali.');
        }

        $record->update([
            'status' => 'approved',
        ]);

        return redirect()
            ->route('management.agent-approvals')
            ->with('success', 'Agent Core berhasil diaktifkan kembali.');
    }
}
