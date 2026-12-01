<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Restaurants | EES Platform Administration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
        .table th { color:#64736a; font-size:12px; text-transform:uppercase; white-space:nowrap; }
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
        <h1 class="h3 fw-bold">Restaurant management</h1>
        <p class="text-secondary">All restaurants registered on EES Restaurant Manager.</p>
    </div>

    @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if (session('status')) <div class="alert alert-info">{{ session('status') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

    <div class="card panel mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('platform.restaurants.index') }}" class="row g-3">
                <div class="col-lg-7">
                    <label class="form-label" for="search">Search</label>
                    <input class="form-control" id="search" name="search"
                           value="{{ $filters['search'] ?? '' }}"
                           placeholder="Restaurant, owner, email or phone">
                </div>
                <div class="col-lg-3">
                    <label class="form-label" for="status">Restaurant status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pending</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                        <option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>Rejected</option>
                        <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended</option>
                    </select>
                </div>
                <div class="col-lg-2 d-flex align-items-end gap-2">
                    <button class="btn btn-success flex-grow-1">Apply</button>
                    <a href="{{ route('platform.restaurants.index') }}" class="btn btn-outline-secondary">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card panel">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0">Registered restaurants</h2>
                <span class="text-secondary small">{{ $restaurants->total() }} total</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr>
                        <th>Restaurant</th><th>Owner</th><th>Contact</th><th>Staff</th>
                        <th>Menu items</th><th>Orders</th><th>Payments</th><th>Status</th><th></th>
                    </tr></thead>
                    <tbody>
                    @forelse ($restaurants as $restaurant)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $restaurant->name }}</div>
                                <div class="small text-secondary">Registered {{ $restaurant->created_at?->format('d M Y') }}</div>
                            </td>
                            <td>
                                {{ $restaurant->owner?->name ?? 'Not assigned' }}
                                <div class="small text-secondary">{{ $restaurant->owner?->email ?? '—' }}</div>
                            </td>
                            <td>
                                {{ $restaurant->email ?? '—' }}
                                <div class="small text-secondary">{{ $restaurant->phone ?? '' }}</div>
                            </td>
                            <td>{{ $restaurant->users_count }}</td>
                            <td>{{ $restaurant->menu_items_count }}</td>
                            <td>{{ $restaurant->orders_count }}</td>
                            <td>{{ $restaurant->payments_count }}</td>
                            <td>
                                <span class="badge {{ $restaurant->status === 'active' ? 'text-bg-success' : ($restaurant->status === 'pending' ? 'text-bg-warning' : ($restaurant->status === 'rejected' ? 'text-bg-danger' : 'text-bg-secondary')) }}">
                                    {{ ucfirst($restaurant->status) }}
                                </span>
                            </td>
                            <td><a class="btn btn-sm btn-outline-success"
                                   href="{{ route('platform.restaurants.show', $restaurant) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-secondary py-5">No restaurants match your search.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $restaurants->links() }}
        </div>
    </div>
</main>
</body>
</html>
