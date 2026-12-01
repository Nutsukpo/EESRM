<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Platform Dashboard | EES Restaurant Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f3f6f4; color: #26372e; }
        .topbar { background: #173b2d; color: white; }
        .stat-card { border: 0; border-radius: 13px; box-shadow: 0 4px 18px rgba(0,0,0,.04); }
        .stat-label { color: #738178; font-size: 13px; }
        .stat-number { font-size: 27px; font-weight: 800; color: #173b2d; }
        .section-card { border: 0; border-radius: 13px; }
        .table th { color: #64736a; font-size: 12px; text-transform: uppercase; }
    </style>
</head>
<body>
    <nav class="topbar py-3">
        <div class="container-fluid px-4 d-flex justify-content-between align-items-center">
            <div>
                <strong>EES Technologies Ghana</strong>
                <div class="small opacity-75">Platform Administration</div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="small">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('platform.logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-light">Sign out</button>
                </form>
            </div>
        </div>
    </nav>

    <main class="container-fluid px-4 py-4">
        <div class="mb-4">
            <h1 class="h3 fw-bold">Platform overview</h1>
        <div class="mb-3">
            <a href="{{ route('platform.users.index') }}"
               class="btn btn-outline-primary">
                <i class="bi bi-people"></i> Manage users
            </a>
        </div>

            <div class="mt-3 d-flex flex-wrap gap-2">
                <a href="{{ route('platform.applications.index') }}" class="btn btn-warning">
                    Restaurant Applications ({{ $statistics['pending_restaurants'] }})
                </a>
                <a href="{{ route('platform.restaurants.index') }}" class="btn btn-success">
                    Manage restaurants
                </a>
            </div>

            <div class="mt-2">
                <a href="{{ route('platform.audit-logs.index') }}" class="btn btn-outline-dark">
                    <i class="bi bi-shield-check me-1"></i> Global audit logs
                </a>
            </div>

            <div class="mt-2 d-flex flex-wrap gap-2">
                <a href="{{ route('platform.payments.index') }}" class="btn btn-outline-success">
                    Payment transactions
                </a>
                <a href="{{ route('platform.payments.revenue') }}" class="btn btn-outline-primary">
                    Revenue overview
                </a>
                <a href="{{ route('platform.subscription-plans.index') }}" class="btn btn-outline-dark">
                    Subscription plans
                </a>
                <a href="{{ route('platform.subscription-payments.index') }}" class="btn btn-outline-success">
                    Subscription payment reviews
                </a>
            </div>
            <p class="text-secondary mb-0">
                Overview of all restaurants operating on EES Restaurant Manager.
            </p>
        </div>

        <div class="row g-3 mb-4">
            @foreach ([
                ['Restaurants', $statistics['restaurants']],
                ['Pending applications', $statistics['pending_restaurants']],
                ['Active restaurants', $statistics['active_restaurants']],
                ['Rejected applications', $statistics['rejected_restaurants']],
                ['Suspended restaurants', $statistics['suspended_restaurants']],
                ['Registered users', $statistics['users']],
                ['Restaurant owners', $statistics['owners']],
                ['Total orders', $statistics['orders']],
                ['Payment records', $statistics['payments']],
                ['Paid sales value', 'GH₵ ' . number_format($statistics['sales'], 2)],
            ] as [$label, $value])
                <div class="col-6 col-md-4 col-xl-3">
                    <div class="card stat-card h-100">
                        <div class="card-body">
                            <div class="stat-label">{{ $label }}</div>
                            <div class="stat-number">{{ $value }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card section-card">
            <div class="card-body">
                <h2 class="h5 fw-bold mb-3">Recently registered restaurants</h2>

                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Restaurant</th>
                                <th>Owner</th>
                                <th>Owner email</th>
                                <th>Status</th>
                                <th>Registered</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentBusinesses as $business)
                                <tr>
                                    <td class="fw-semibold">{{ $business->name }}</td>
                                    <td>{{ $business->owner_name ?? 'Not assigned' }}</td>
                                    <td>{{ $business->owner_email ?? '—' }}</td>
                                    <td>
                                        {{-- application status badge --}}
                                        <span class="badge {{ $business->status === 'active' ? 'text-bg-success' : ($business->status === 'pending' ? 'text-bg-warning' : ($business->status === 'rejected' ? 'text-bg-danger' : 'text-bg-secondary')) }}">
                                            {{ ucfirst($business->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $business->created_at ? \Illuminate\Support\Carbon::parse($business->created_at)->format('d M Y') : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-4">
                                        No restaurants registered yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <p class="small text-secondary mt-3">
            Platform-wide figures include records from all restaurants.
        </p>
    </main>
</body>
</html>
