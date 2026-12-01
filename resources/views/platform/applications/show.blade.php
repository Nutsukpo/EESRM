<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Review {{ $business->name }} | EES Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
    </style>
</head>
<body>
<nav class="topbar py-3">
    <div class="container-fluid px-4 d-flex justify-content-between align-items-center">
        <div><strong>EES Technologies Ghana</strong><div class="small opacity-75">Platform Administration</div></div>
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('platform.dashboard') }}" class="btn btn-sm btn-outline-light">Dashboard</a>
            <span class="small">{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('platform.logout') }}">@csrf
                <button class="btn btn-sm btn-outline-light">Sign out</button>
            </form>
        </div>
    </div>
</nav>
<main class="container py-4">
    <div class="mb-3"><a href="{{ route('platform.applications.index') }}">&larr; Restaurant applications</a></div>
    @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

    <div class="card panel mb-4"><div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div>
                <h1 class="h3 fw-bold">{{ $business->name }}</h1>
                <span class="badge {{ $business->status === 'pending' ? 'text-bg-warning' : ($business->status === 'active' ? 'text-bg-success' : ($business->status === 'rejected' ? 'text-bg-danger' : 'text-bg-secondary')) }}">
                    {{ ucfirst($business->status) }}
                </span>
            </div>
            <div class="small text-secondary">Application #{{ $business->id }}<br>Submitted {{ $business->created_at?->format('d M Y H:i') }}</div>
        </div>
        <hr>
        <div class="row g-4">
            <div class="col-md-6">
                <h2 class="h6 text-secondary text-uppercase">Applicant / owner</h2>
                <div class="fw-semibold">{{ $business->owner?->name ?? 'Not assigned' }}</div>
                <div>{{ $business->owner?->email ?? 'No email' }}</div>
            </div>
            <div class="col-md-6">
                <h2 class="h6 text-secondary text-uppercase">Restaurant contact</h2>
                <div>{{ $business->email ?? 'No business email' }}</div>
                <div>{{ $business->phone ?? 'No phone' }}</div>
                <div>{{ $business->address ?? 'No address supplied' }}</div>
            </div>
        </div>

        @if ($business->status === 'pending')
            <hr>
            <div class="row g-4">
                <div class="col-md-6">
                    <h2 class="h5 fw-bold text-success">Approve application</h2>
                    <p class="text-secondary">Approval activates this restaurant and allows its owner to sign in.</p>
                    <form method="POST" action="{{ route('platform.applications.approve', $business) }}"
                          onsubmit="return confirm('Approve this restaurant application?');">
                        @csrf
                        @method('PATCH')
                        <button class="btn btn-success">Approve restaurant</button>
                    </form>
                </div>
                <div class="col-md-6">
                    <h2 class="h5 fw-bold text-danger">Reject application</h2>
                    <p class="text-secondary">A reason is required and will be retained in the application record.</p>
                    <form method="POST" action="{{ route('platform.applications.reject', $business) }}">
                        @csrf
                        @method('PATCH')
                        <label class="form-label" for="rejection_reason">Reason for rejection</label>
                        <textarea class="form-control mb-3" id="rejection_reason" name="rejection_reason"
                                  rows="4" minlength="5" maxlength="3000" required>{{ old('rejection_reason') }}</textarea>
                        <button class="btn btn-danger"
                                onclick="return confirm('Reject this restaurant application?');">Reject application</button>
                    </form>
                </div>
            </div>
        @elseif ($business->status === 'active')
            <hr>
            <div class="alert alert-success mb-0">
                Approved {{ $business->approved_at?->format('d M Y H:i') ?? '—' }}
                by {{ $business->approver?->name ?? 'Platform administrator' }}.
            </div>
        @elseif ($business->status === 'rejected')
            <hr>
            <div class="alert alert-danger mb-0">
                <strong>Rejection reason:</strong> {{ $business->rejection_reason ?? 'No reason recorded.' }}
                <div class="small mt-2">Rejected {{ $business->rejected_at?->format('d M Y H:i') ?? '—' }}
                    by {{ $business->rejector?->name ?? 'Platform administrator' }}.</div>
            </div>
        @else
            <hr><div class="alert alert-secondary mb-0">This restaurant is currently suspended.</div>
        @endif
    </div></div>

    <div class="card panel"><div class="card-body">
        <h2 class="h5 fw-bold mb-3">Application audit history</h2>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Event</th><th>Performed by</th><th>Description</th><th>Date</th></tr></thead>
            <tbody>
            @forelse ($auditLogs as $log)
                <tr>
                    <td>{{ $log->action }}</td>
                    <td>{{ $log->user?->name ?? 'System' }}</td>
                    <td>{{ $log->description }}</td>
                    <td>{{ $log->created_at?->format('d M Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-secondary text-center">No application decisions recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div></div>
</main>
</body>
</html>
