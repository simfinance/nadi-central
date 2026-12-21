@extends('layouts.app')

@section('title', 'Agents - NADI Console')

@section('breadcrumb', 'Management / Agents')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Agents</h1>
            <p class="text-muted mb-0">Inventory of registered NADI Agent Core instances.</p>
        </div>
        <a href="{{ route('management.agent-approvals') }}" class="btn btn-primary">Agent Core Approval</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card card-body h-100">
                <div class="text-muted small">Total Agents</div>
                <div class="fs-3 fw-semibold">{{ number_format($totalAgents) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-body h-100">
                <div class="text-muted small">Installed</div>
                <div class="fs-3 fw-semibold">{{ number_format($installedAgents) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-body h-100">
                <div class="text-muted small">Uninstalled</div>
                <div class="fs-3 fw-semibold">{{ number_format($uninstalledAgents) }}</div>
            </div>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success" role="alert">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="alert alert-warning" role="alert">{{ session('error') }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <strong>Agent Inventory</strong>
        </div>

        <form method="GET" action="{{ route('management.agents') }}" class="card-body border-bottom">
            <div class="row g-2">
                <div class="col-12 col-lg-5">
                    <input
                        type="search"
                        name="search"
                        value="{{ request('search') }}"
                        class="form-control"
                        placeholder="Search agent, server, IP, or version..."
                    >
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <select name="status" class="form-select">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ ucfirst(str_replace('_', ' ', $status)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4 col-lg-2">
                    <select name="installation_state" class="form-select">
                        <option value="">All installation states</option>
                        @foreach ($installationStates as $installationState)
                            <option value="{{ $installationState }}" @selected(request('installation_state') === $installationState)>
                                {{ ucfirst(str_replace('_', ' ', $installationState)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
                <div class="col-6 col-md-2">
                    <a href="{{ route('management.agents') }}" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Agent Instance</th>
                        <th>Server</th>
                        <th>Version</th>
                        <th>Installation</th>
                        <th>Approval</th>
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
                                <div class="small text-muted">{{ $agent->id }}</div>
                            </td>
                            <td>
                                <strong>{{ $agent->server?->hostname ?? 'Unknown server' }}</strong>
                                <div class="small text-muted">{{ $agent->server?->ip_address ?? 'No IP address' }}</div>
                            </td>
                            <td>
                                {{ $agent->agent_version ?? '—' }}
                                <div class="small text-muted">Protocol {{ $agent->protocol_version ?? '—' }}</div>
                            </td>
                            <td>{{ ucfirst(str_replace('_', ' ', $agent->installation_state)) }}</td>
                            <td>
                                <span class="badge text-bg-secondary">{{ ucfirst($agent->status) }}</span>
                            </td>
                            <td>{{ number_format($agent->applications_count) }}</td>
                            <td>
                                @if ($agent->last_heartbeat_at)
                                    {{ $agent->last_heartbeat_at->format('d M Y H:i:s') }}
                                    <div class="small text-muted">{{ $agent->last_heartbeat_at->diffForHumans() }}</div>
                                @else
                                    <span class="text-muted">Never</span>
                                @endif
                            </td>
                            <td>
                                {{ $agent->installed_at?->format('d M Y H:i:s') ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No Agent Core registrations found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($agents->hasPages())
            <div class="card-footer">
                {{ $agents->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
