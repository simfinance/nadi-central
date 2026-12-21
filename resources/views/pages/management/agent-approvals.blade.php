@extends('layouts.app')

@section('title', 'Agent Core Approval - NADI Console')

@section('breadcrumb', 'Management / Agent Core Approval')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Agent Core Approval</h1>
            <p class="text-muted mb-0">Approve or suspend host-level telemetry producers independently from Laravel applications.</p>
        </div>
        <a href="{{ route('management.agents') }}" class="btn btn-outline-secondary">Agent Inventory</a>
    </div>

    @if (session('success'))
        <div class="alert alert-success" role="alert">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="alert alert-warning" role="alert">{{ session('error') }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <strong>Registered Agent Core instances</strong>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Server</th>
                        <th>Agent Instance</th>
                        <th>Version</th>
                        <th>Applications</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agents as $agent)
                        <tr>
                            <td>
                                <strong>{{ $agent->server?->hostname ?? 'Unknown server' }}</strong>
                                <div class="small text-muted">{{ $agent->server?->ip_address ?? 'No IP address' }}</div>
                            </td>
                            <td><code>{{ $agent->agent_instance_id }}</code></td>
                            <td>{{ $agent->agent_version ?? '—' }}</td>
                            <td>{{ number_format($agent->applications_count) }}</td>
                            <td><span class="badge text-bg-secondary">{{ ucfirst($agent->status) }}</span></td>
                            <td class="text-end">
                                @if (in_array($agent->status, ['pending', 'registered'], true))
                                    <form method="POST" action="{{ route('management.agents.approve', $agent->id) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success">Approve Agent Core</button>
                                    </form>
                                    <form method="POST" action="{{ route('management.agents.reject', $agent->id) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                    </form>
                                @elseif ($agent->status === 'approved')
                                    <form method="POST" action="{{ route('management.agents.suspend', $agent->id) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Suspend</button>
                                    </form>
                                @elseif ($agent->status === 'suspended')
                                    <form method="POST" action="{{ route('management.agents.reactivate', $agent->id) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success">Reactivate</button>
                                    </form>
                                @else
                                    <span class="text-muted">No action</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No installed Agent Core registrations found.</td>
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
