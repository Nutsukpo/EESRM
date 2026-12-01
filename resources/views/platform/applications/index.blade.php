<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Restaurant Applications | EES Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
        .table th { color:#64736a; font-size:12px; text-transform:uppercase; }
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
<main class="container-fluid px-4 py-4">
    <div class="mb-4">
        <h1 class="h3 fw-bold">Restaurant applications</h1>
        <p class="text-secondary">Review new restaurant registrations and make approval decisions.</p>
    </div>
    @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

    <div class="card panel mb-4"><div class="card-body">
        <form method="GET" action="{{ route('platform.applications.index') }}" class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="search">Search</label>
                <input class="form-control" id="search" name="search"
                       value="{{ $filters['search'] ?? '' }}"
                       placeholder="Restaurant or owner name/email">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    @foreach (['pending' => 'Pending', 'active' => 'Approved', 'rejected' => 'Rejected', 'suspended' => 'Suspended'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['status'] ?? 'pending') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end gap-2">
                <button class="btn btn-success">Apply</button>
                <a href="{{ route('platform.applications.index') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div></div>

    <div class="card panel"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0">Applications</h2>
            <span class="small text-secondary">{{ $applications->total() }} records</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Restaurant</th><th>Applicant</th><th>Contact</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($applications as $application)
                    <tr>
                        <td class="fw-semibold">{{ $application->name }}</td>
                        <td>{{ $application->owner?->name ?? 'Not assigned' }}
                            <div class="small text-secondary">{{ $application->owner?->email }}</div>
                        </td>
                        <td>{{ $application->email ?? '—' }}
                            <div class="small text-secondary">{{ $application->phone ?? '' }}</div>
                        </td>
                        <td>{{ $application->created_at?->format('d M Y H:i') }}</td>
                        <td>
                            <span class="badge {{ $application->status === 'pending' ? 'text-bg-warning' : ($application->status === 'active' ? 'text-bg-success' : ($application->status === 'rejected' ? 'text-bg-danger' : 'text-bg-secondary')) }}">
                                {{ ucfirst($application->status) }}
                            </span>
                        </td>
                        <td><a class="btn btn-sm btn-outline-success" href="{{ route('platform.applications.show', $application) }}">Review</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-5">No applications found for this status.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $applications->links() }}
    </div></div>
</main>
</body>
</html>
