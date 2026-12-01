<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Revenue Overview | EES Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
        .metric { color:#173b2d; font-size:25px; font-weight:800; }
        .muted-label { color:#738178; font-size:13px; }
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
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Revenue overview</h1>
            <p class="text-secondary mb-0">Completed restaurant payment collections across the platform.</p>
        </div>
        <a href="{{ route('platform.payments.index') }}" class="btn btn-outline-success">Payment transactions</a>
    </div>

    <div class="alert alert-info">
        These figures represent payments collected by restaurants. They are not EES Technologies Ghana revenue,
        subscription income or platform fees.
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Today', $todayRevenue],
            ['This month', $monthRevenue],
            ['This year', $yearRevenue],
        ] as [$label, $value])
            <div class="col-md-4">
                <div class="card panel h-100"><div class="card-body">
                    <div class="muted-label">{{ $label }} — completed payments</div>
                    <div class="metric">GH₵ {{ number_format((float) $value, 2) }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card panel mb-4">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">Custom reporting period</h2>
            <form method="GET" action="{{ route('platform.payments.revenue') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">From date</label>
                    <input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">To date</label>
                    <input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button class="btn btn-success">Generate report</button>
                    <a href="{{ route('platform.payments.revenue') }}" class="btn btn-outline-secondary">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card panel h-100"><div class="card-body">
                <div class="muted-label">Selected period collections</div>
                <div class="metric">GH₵ {{ number_format($periodRevenue, 2) }}</div>
                <div class="small text-secondary">{{ number_format($periodTransactions) }} completed transactions</div>
            </div></div>
        </div>
        <div class="col-md-6">
            <div class="card panel h-100"><div class="card-body">
                <div class="muted-label">Payment methods — selected period</div>
                @forelse ($methodBreakdown as $method)
                    <div class="d-flex justify-content-between border-bottom py-2">
                        <span>{{ ucfirst(str_replace('_', ' ', $method->method)) }}</span>
                        <strong>GH₵ {{ number_format((float) $method->revenue, 2) }}</strong>
                    </div>
                @empty
                    <div class="text-secondary">No completed payments in this period.</div>
                @endforelse
            </div></div>
        </div>
    </div>

    <div class="card panel mb-4">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">Restaurant sales performance</h2>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Restaurant</th><th>Completed transactions</th><th>Collections</th></tr></thead>
                    <tbody>
                    @forelse ($restaurantPerformance as $restaurant)
                        <tr>
                            <td class="fw-semibold">{{ $restaurant->name }}</td>
                            <td>{{ number_format($restaurant->transaction_count) }}</td>
                            <td class="fw-semibold">GH₵ {{ number_format((float) $restaurant->revenue, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-secondary">No completed collections in this period.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card panel">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">Daily collections</h2>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Date</th><th>Transactions</th><th>Collections</th></tr></thead>
                    <tbody>
                    @forelse ($dailyRevenue as $day)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($day->revenue_date)->format('d M Y') }}</td>
                            <td>{{ number_format($day->transaction_count) }}</td>
                            <td class="fw-semibold">GH₵ {{ number_format((float) $day->revenue, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-secondary">No daily collections found.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
</body>
</html>
