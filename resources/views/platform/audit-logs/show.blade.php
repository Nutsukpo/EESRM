@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="page-heading mb-1">Audit Record #{{ $log->id }}</h1>
            <p class="page-description mb-0">Read-only details of this recorded event.</p>
        </div>
        <a href="{{ route('platform.audit-logs.index') }}"
           class="btn btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i> Back to audit logs
        </a>
    </div>

    <div class="content-card p-3 p-lg-4 mb-4">
        <h2 class="h5 fw-bold mb-3">Event information</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="text-secondary small">Date and time</div>
                <div class="fw-semibold">{{ $log->created_at?->format('d M Y, H:i:s') ?? '—' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-secondary small">Action</div>
                <div class="fw-semibold">{{ \Illuminate\Support\Str::headline($log->action) }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-secondary small">Performed by</div>
                <div class="fw-semibold">{{ $log->user?->name ?? 'System / Deleted user' }}</div>
                <div class="text-secondary small">{{ $log->user?->email ?? '—' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-secondary small">Restaurant / Scope</div>
                <div class="fw-semibold">{{ $log->business?->name ?? 'EES Platform' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-secondary small">IP address</div>
                <div>{{ $log->ip_address ?? '—' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-secondary small">Affected record</div>
                <div>
                    {{ $log->auditable_type ? class_basename($log->auditable_type) : 'Not linked' }}
                    @if ($log->auditable_id)
                        #{{ $log->auditable_id }}
                    @endif
                </div>
            </div>
            <div class="col-12">
                <div class="text-secondary small">Description</div>
                <div>{{ $log->description ?? 'No description provided.' }}</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <div class="content-card p-3 p-lg-4 h-100">
                <h2 class="h5 fw-bold mb-3">Previous values</h2>
                @if ($log->old_values)
                    <pre class="bg-light border rounded p-3 mb-0 text-wrap"><code>{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</code></pre>
                @else
                    <p class="text-secondary mb-0">No previous values were recorded.</p>
                @endif
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="content-card p-3 p-lg-4 h-100">
                <h2 class="h5 fw-bold mb-3">New values</h2>
                @if ($log->new_values)
                    <pre class="bg-light border rounded p-3 mb-0 text-wrap"><code>{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</code></pre>
                @else
                    <p class="text-secondary mb-0">No new values were recorded.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="content-card p-3 p-lg-4 mt-4">
        <h2 class="h5 fw-bold mb-2">Browser information</h2>
        <div class="text-secondary small">User agent</div>
        <div class="text-break">{{ $log->user_agent ?? 'Not recorded' }}</div>
    </div>
</div>
@endsection
