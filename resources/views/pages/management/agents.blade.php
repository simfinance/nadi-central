@extends('layouts.app')

@section('title', 'Agents - NADI Console')

@section('breadcrumb', 'Management / Agents')

@section('content')
<div class="agents-page">
    <div class="agents-header">
        <div>
            <h1>Agent &amp; Server Inventory</h1>
            <p>Server identities registered by Agent Core and Laravel Agent installations.</p>
        </div>
        <a href="{{ route('management.agent-approvals') }}" class="agents-button agents-button-primary">Agent Core Approval</a>
    </div>

    <div class="agents-summary">
        <div class="agents-summary-card">
            <span>Producer Identities</span>
            <strong>{{ number_format($totalAgents) }}</strong>
        </div>
        <div class="agents-summary-card">
            <span>Agent Core Installed</span>
            <strong>{{ number_format($installedAgents) }}</strong>
        </div>
        <div class="agents-summary-card">
            <span>Agent Core Not Installed</span>
            <strong>{{ number_format($uninstalledAgents) }}</strong>
        </div>
    </div>

    <section class="agents-panel">
        <div class="agents-panel-header">
            <div>
                <h2>Agent Inventory</h2>
                <p>Server assignments, installation state, and approval state.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('management.agents') }}" class="agents-filters">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Search agent, server, IP, or version...">
            <select name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                @endforeach
            </select>
            <select name="installation_state">
                <option value="">All installation states</option>
                @foreach ($installationStates as $installationState)
                    <option value="{{ $installationState }}" @selected(request('installation_state') === $installationState)>{{ ucfirst(str_replace('_', ' ', $installationState)) }}</option>
                @endforeach
            </select>
            <button type="submit" class="agents-button agents-button-primary">Filter</button>
            <a href="{{ route('management.agents') }}" class="agents-button agents-button-secondary">Reset</a>
        </form>

        <div class="agents-table-wrap">
            <table class="agents-table">
                <thead>
                    <tr>
                        <th>Agent Instance</th>
                        <th>Server</th>
                        <th>Version</th>
                        <th>Agent Core Runtime</th>
                        <th>Agent Core Approval</th>
                        <th>Applications</th>
                        <th>Last Heartbeat</th>
                        <th>Installed At</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agents as $agent)
                        <tr>
                            <td>
                                <code>{{ $agent->agent_instance_id }}</code>
                                <small>{{ $agent->id }}</small>
                            </td>
                            <td>
                                <strong>{{ $agent->server?->hostname ?? 'Unknown server' }}</strong>
                                <small>{{ $agent->server?->ip_address ?? 'No IP address' }}</small>
                            </td>
                            <td>
                                {{ $agent->agent_version ?? '—' }}
                                <small>Protocol {{ $agent->protocol_version ?? '—' }}</small>
                            </td>
                            <td>{{ $agent->installation_state === 'installed' ? 'Installed' : 'Not installed' }}</td>
                            <td>
                                @if ($agent->installation_state === 'installed')
                                    <span class="agents-status">{{ ucfirst($agent->status) }}</span>
                                @else
                                    <span class="agents-muted">Not applicable</span>
                                @endif
                            </td>
                            <td>{{ number_format($agent->applications_count) }}</td>
                            <td>
                                @if ($agent->last_heartbeat_at)
                                    {{ $agent->last_heartbeat_at->format('d M Y H:i:s') }}
                                    <small>{{ $agent->last_heartbeat_at->diffForHumans() }}</small>
                                @else
                                    <span class="agents-muted">Never</span>
                                @endif
                            </td>
                            <td>{{ $agent->installed_at?->format('d M Y H:i:s') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="agents-empty">No Agent Core registrations found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($agents->hasPages())
            <div class="agents-pagination">{{ $agents->links() }}</div>
        @endif
    </section>
</div>

@push('styles')
<style>
    .agents-page
    {
        display: flex;
        flex-direction: column;
        gap: 22px;
    }

    .agents-header
    {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
    }

    .agents-header h1
    {
        margin: 0;
        color: var(--ink);
        font-size: 26px;
        font-weight: 800;
    }

    .agents-header p
    {
        margin: 6px 0 0;
        color: var(--muted);
        font-size: 13px;
    }

    .agents-summary
    {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
    }

    .agents-summary-card,
    .agents-panel
    {
        border: 1px solid var(--line);
        border-radius: 16px;
        background: var(--surface);
        box-shadow: var(--shadow);
    }

    .agents-summary-card
    {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 18px 20px;
    }

    .agents-summary-card span
    {
        color: var(--muted);
        font-size: 12px;
        font-weight: 600;
    }

    .agents-summary-card strong
    {
        color: var(--ink);
        font-size: 26px;
        font-weight: 800;
    }

    .agents-panel
    {
        overflow: hidden;
    }

    .agents-panel-header
    {
        padding: 20px 22px;
        border-bottom: 1px solid var(--line);
    }

    .agents-panel-header h2
    {
        margin: 0;
        color: var(--ink);
        font-size: 16px;
        font-weight: 800;
    }

    .agents-panel-header p
    {
        margin: 5px 0 0;
        color: var(--muted);
        font-size: 12px;
    }

    .agents-filters
    {
        display: grid;
        grid-template-columns: minmax(220px, 1fr) minmax(150px, 190px) minmax(150px, 190px) auto auto;
        gap: 9px;
        padding: 16px 20px;
        border-bottom: 1px solid var(--line);
    }

    .agents-filters input,
    .agents-filters select
    {
        min-width: 0;
        height: 40px;
        padding: 0 12px;
        border: 1px solid var(--line);
        border-radius: 9px;
        background: var(--surface-2);
        color: var(--ink);
        font: 500 12px var(--font);
    }

    .agents-button
    {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 38px;
        padding: 0 14px;
        border: 1px solid transparent;
        border-radius: 9px;
        font: 700 12px var(--font);
        text-decoration: none;
        cursor: pointer;
    }

    .agents-button-primary
    {
        background: var(--brand);
        color: #ffffff;
    }

    .agents-button-secondary
    {
        border-color: var(--line);
        background: transparent;
        color: var(--muted);
    }

    .agents-table-wrap
    {
        overflow-x: auto;
    }

    .agents-table
    {
        width: 100%;
        border-collapse: collapse;
        white-space: nowrap;
    }

    .agents-table th
    {
        padding: 12px 16px;
        border-bottom: 1px solid var(--line);
        background: var(--surface-2);
        color: var(--muted);
        text-align: left;
        font: 700 10px var(--mono);
        text-transform: uppercase;
    }

    .agents-table td
    {
        padding: 14px 16px;
        border-bottom: 1px solid var(--line);
        color: var(--ink);
        font-size: 12px;
        vertical-align: middle;
    }

    .agents-table tr:last-child td
    {
        border-bottom: 0;
    }

    .agents-table td small
    {
        display: block;
        margin-top: 4px;
        color: var(--muted);
        font: 500 10px var(--mono);
    }

    .agents-table code
    {
        color: var(--accent);
        font-size: 10px;
    }

    .agents-status
    {
        display: inline-flex;
        padding: 5px 9px;
        border: 1px solid var(--line);
        border-radius: 999px;
        background: var(--surface-2);
        color: var(--muted);
        font: 700 10px var(--mono);
    }

    .agents-muted,
    .agents-empty
    {
        color: var(--muted);
    }

    .agents-empty
    {
        padding: 38px 16px !important;
        text-align: center;
    }

    .agents-pagination
    {
        padding: 16px 20px;
        border-top: 1px solid var(--line);
    }

    @media (max-width: 900px)
    {
        .agents-filters
        {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 600px)
    {
        .agents-summary
        {
            grid-template-columns: 1fr;
        }

        .agents-filters
        {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush
@endsection
