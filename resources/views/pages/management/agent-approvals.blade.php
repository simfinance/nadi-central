@extends('layouts.app')

@section('title', 'Agent Core Approval - NADI Console')

@section('breadcrumb', 'Management / Agent Core Approval')

@section('content')
<div class="agent-approval-page">
    <div class="agent-approval-header">
        <div>
            <h1>Agent Core Approval</h1>
            <p>Approve, reject, suspend, or reactivate host telemetry independently from Laravel application approval.</p>
        </div>
        <a href="{{ route('management.agents') }}" class="agent-approval-button agent-approval-button-secondary">Agent Inventory</a>
    </div>

    @if (session('success'))
        <div class="agent-approval-alert agent-approval-alert-success">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="agent-approval-alert">{{ session('error') }}</div>
    @endif

    <section class="agent-approval-panel">
        <div class="agent-approval-panel-header">
            <h2>Registered Agent Core instances</h2>
            <p>Only Agent Core status controls host-level telemetry. Laravel application telemetry follows each application's own approval state.</p>
        </div>

        <div class="agent-approval-table-wrap">
            <table class="agent-approval-table">
                <thead>
                    <tr>
                        <th>Server</th>
                        <th>Agent Instance</th>
                        <th>Version</th>
                        <th>Applications</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agents as $agent)
                        <tr>
                            <td>
                                <strong>{{ $agent->server?->hostname ?? 'Unknown server' }}</strong>
                                <small>{{ $agent->server?->ip_address ?? 'No IP address' }}</small>
                            </td>
                            <td><code>{{ $agent->agent_instance_id }}</code></td>
                            <td>{{ $agent->agent_version ?? '—' }}</td>
                            <td>{{ number_format($agent->applications_count) }}</td>
                            <td><span class="agent-approval-status">{{ ucfirst($agent->status) }}</span></td>
                            <td class="agent-approval-actions">
                                @if (in_array($agent->status, ['pending', 'registered'], true))
                                    <form method="POST" action="{{ route('management.agents.approve', $agent->id) }}">
                                        @csrf
                                        <button type="submit" class="agent-approval-button agent-approval-button-primary">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('management.agents.reject', $agent->id) }}">
                                        @csrf
                                        <button type="submit" class="agent-approval-button agent-approval-button-danger">Reject</button>
                                    </form>
                                @elseif ($agent->status === 'approved')
                                    <form method="POST" action="{{ route('management.agents.suspend', $agent->id) }}">
                                        @csrf
                                        <button type="submit" class="agent-approval-button agent-approval-button-danger">Suspend</button>
                                    </form>
                                @elseif ($agent->status === 'suspended')
                                    <form method="POST" action="{{ route('management.agents.reactivate', $agent->id) }}">
                                        @csrf
                                        <button type="submit" class="agent-approval-button agent-approval-button-primary">Reactivate</button>
                                    </form>
                                @else
                                    <span class="agent-approval-muted">No action</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="agent-approval-empty">No installed Agent Core registrations found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($agents->hasPages())
            <div class="agent-approval-pagination">{{ $agents->links() }}</div>
        @endif
    </section>
</div>

@push('styles')
<style>
    .agent-approval-page
    {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .agent-approval-header
    {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
    }

    .agent-approval-header h1
    {
        margin: 0;
        color: var(--ink);
        font-size: 26px;
        font-weight: 800;
    }

    .agent-approval-header p
    {
        max-width: 760px;
        margin: 6px 0 0;
        color: var(--muted);
        font-size: 13px;
        line-height: 1.6;
    }

    .agent-approval-panel
    {
        overflow: hidden;
        border: 1px solid var(--line);
        border-radius: 16px;
        background: var(--surface);
        box-shadow: var(--shadow);
    }

    .agent-approval-panel-header
    {
        padding: 20px 22px;
        border-bottom: 1px solid var(--line);
    }

    .agent-approval-panel-header h2
    {
        margin: 0;
        color: var(--ink);
        font-size: 16px;
        font-weight: 800;
    }

    .agent-approval-panel-header p
    {
        margin: 6px 0 0;
        color: var(--muted);
        font-size: 12px;
        line-height: 1.6;
    }

    .agent-approval-alert
    {
        padding: 12px 15px;
        border: 1px solid color-mix(in srgb, var(--danger) 35%, transparent);
        border-radius: 10px;
        background: color-mix(in srgb, var(--danger) 8%, var(--surface));
        color: var(--danger);
        font-size: 12px;
    }

    .agent-approval-alert-success
    {
        border-color: color-mix(in srgb, var(--ok) 35%, transparent);
        background: var(--ok-soft);
        color: var(--ok);
    }

    .agent-approval-table-wrap
    {
        overflow-x: auto;
    }

    .agent-approval-table
    {
        width: 100%;
        border-collapse: collapse;
        white-space: nowrap;
    }

    .agent-approval-table th
    {
        padding: 12px 16px;
        border-bottom: 1px solid var(--line);
        background: var(--surface-2);
        color: var(--muted);
        text-align: left;
        font: 700 10px var(--mono);
        text-transform: uppercase;
    }

    .agent-approval-table td
    {
        padding: 14px 16px;
        border-bottom: 1px solid var(--line);
        color: var(--ink);
        font-size: 12px;
        vertical-align: middle;
    }

    .agent-approval-table tr:last-child td
    {
        border-bottom: 0;
    }

    .agent-approval-table small
    {
        display: block;
        margin-top: 4px;
        color: var(--muted);
        font: 500 10px var(--mono);
    }

    .agent-approval-table code
    {
        color: var(--accent);
        font-size: 10px;
    }

    .agent-approval-status
    {
        display: inline-flex;
        padding: 5px 9px;
        border: 1px solid var(--line);
        border-radius: 999px;
        background: var(--surface-2);
        color: var(--muted);
        font: 700 10px var(--mono);
        text-transform: capitalize;
    }

    .agent-approval-actions
    {
        display: flex;
        align-items: center;
        gap: 7px;
    }

    .agent-approval-actions form
    {
        margin: 0;
    }

    .agent-approval-button
    {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 36px;
        padding: 0 12px;
        border: 1px solid transparent;
        border-radius: 8px;
        font: 700 11px var(--font);
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
    }

    .agent-approval-button-primary
    {
        background: var(--brand);
        color: #ffffff;
    }

    .agent-approval-button-secondary
    {
        border-color: var(--line);
        background: var(--surface-2);
        color: var(--muted);
    }

    .agent-approval-button-danger
    {
        border-color: color-mix(in srgb, var(--danger) 35%, transparent);
        background: color-mix(in srgb, var(--danger) 8%, var(--surface));
        color: var(--danger);
    }

    .agent-approval-muted,
    .agent-approval-empty
    {
        color: var(--muted);
    }

    .agent-approval-empty
    {
        padding: 38px 16px !important;
        text-align: center;
    }

    .agent-approval-pagination
    {
        padding: 16px 20px;
        border-top: 1px solid var(--line);
    }

    @media (max-width: 700px)
    {
        .agent-approval-actions
        {
            align-items: flex-start;
            flex-direction: column;
        }
    }
</style>
@endpush
@endsection
