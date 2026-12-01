<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Transactions | EES Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
        .metric { color:#173b2d; font-size:24px; font-weight:800; }
        .muted-label { color:#738178; font-size:13px; }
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
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Payment transactions</h1>
            <p class="text-secondary mb-0">Global payment records across all restaurants.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('platform.payments.revenue') }}" class="btn btn-outline-primary">Revenue overview</a>
            <a href="{{ route('platform.payments.export', request()->query()) }}" class="btn btn-success">Export CSV</a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['All transactions', number_format($statistics['transactions'])],
            ['Completed transactions', number_format($statistics['completed'])],
            ['Pending transactions', number_format($statistics['pending'])],
            ['Completed collections', 'GH₵ '.number_format($statistics['collected'], 2)],
        ] as [$label, $value])
            <div class="col-6 col-xl-3">
                <div class="card panel h-100"><div class="card-body">
                    <div class="muted-label">{{ $label }}</div>
                    <div class="metric">{{ $value }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card panel mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('platform.payments.index') }}">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <input type="text" name="search" class="form-control"
                               value="{{ $filters['search'] ?? '' }}"
                               placeholder="Reference, order, restaurant or cashier">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Restaurant</label>
                        <select name="business_id" class="form-select">
                            <option value="">All restaurants</option>
                            @foreach ($businesses as $business)
                                <option value="{{ $business->id }}" @selected(($filters['business_id'] ?? '') == $business->id)>
                                    {{ $business->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Method</label>
                        <select name="method" class="form-select">
                            <option value="">All methods</option>
                            @foreach (['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'card' => 'Card'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['method'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach (['pending', 'completed', 'failed', 'refunded'] as $status)
                                <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>
                                    {{ ucfirst($status) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Cashier</label>
                        <select name="user_id" class="form-select">
                            <option value="">All cashiers</option>
                            @foreach ($cashiers as $cashier)
                                <option value="{{ $cashier->id }}" @selected(($filters['user_id'] ?? '') == $cashier->id)>
                                    {{ $cashier->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">From</label>
                        <input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">To</label>
                        <input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}">
                    </div>
                    <div class="col-md-8 d-flex gap-2">
                        <button class="btn btn-success">Apply filters</button>
                        <a href="{{ route('platform.payments.index') }}" class="btn btn-outline-secondary">Clear</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card panel">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0">Transaction register</h2>
                <span class="small text-secondary">{{ $payments->total() }} records</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                    <tr>
                        <th>Payment</th><th>Restaurant</th><th>Order</th><th>Method</th>
                        <th>Amount</th><th>Status</th><th>Received by</th><th>Paid at</th><th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td>#{{ $payment->id }}<div class="small text-secondary">{{ $payment->payment_reference ?? 'No reference' }}</div></td>
                            <td>{{ $payment->business?->name ?? '—' }}</td>
                            <td>{{ $payment->order?->order_number ?? '—' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td>
                            <td class="fw-semibold">GH₵ {{ number_format((float) $payment->amount, 2) }}</td>
                            <td>
                                <span class="badge
                                    {{ $payment->status === 'completed' ? 'text-bg-success' : '' }}
                                    {{ $payment->status === 'pending' ? 'text-bg-warning' : '' }}
                                    {{ in_array($payment->status, ['failed', 'refunded']) ? 'text-bg-secondary' : '' }}">
                                    {{ ucfirst($payment->status) }}
                                </span>
                            </td>
                            <td>{{ $payment->receivedBy?->name ?? '—' }}</td>
                            <td>{{ $payment->paid_at?->format('d M Y H:i') ?? $payment->created_at?->format('d M Y H:i') }}</td>
                            <td><a class="btn btn-sm btn-outline-success" href="{{ route('platform.payments.show', $payment) }}">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-secondary py-4">No payment transactions found.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $payments->links() }}
        </div>
    </div>

    <p class="small text-secondary mt-3">
        Completed collections are restaurant payment receipts. They are not EES platform income.
    </p>
</main>
</body>
</html>
