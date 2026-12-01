<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $business->name }} | EES Platform Administration</title>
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
    <div class="mb-3">
        <a href="{{ route('platform.restaurants.index') }}" class="text-decoration-none">&larr; All restaurants</a>
    </div>

    @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if (session('status')) <div class="alert alert-info">{{ session('status') }}</div> @endif

    <div class="card panel mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <h1 class="h3 fw-bold mb-0">{{ $business->name }}</h1>
                        <span class="badge {{ $business->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">
                            {{ ucfirst($business->status) }}
                        </span>
                    </div>
                    <div class="text-secondary">{{ $business->email ?? 'No email' }} · {{ $business->phone ?? 'No phone' }}</div>
                    <div class="text-secondary small mt-1">{{ $business->address ?? 'No address recorded' }}</div>
                    <div class="small text-secondary mt-2">Registered {{ $business->created_at?->format('d M Y, H:i') }}</div>
                </div>
                @if (in_array($business->status, ['active', 'suspended'], true))
                <form method="POST" action="{{ route('platform.restaurants.status', $business) }}"
                      onsubmit="return confirm('Confirm this restaurant status change?');">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $business->status === 'active' ? 'suspended' : 'active' }}">
                    @if ($business->status === 'active')
                        <button class="btn btn-outline-danger">Suspend restaurant</button>
                    @else
                        <button class="btn btn-success">Activate restaurant</button>
                    @endif
                </form>
                @endif
            </div>
        </div>
    </div>

    <div class="mb-4">
        <a href="{{ route('platform.subscriptions.assign', $business) }}" class="btn btn-outline-primary">
            Manage restaurant subscription
        </a>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Staff members', $business->users_count],
            ['Menu categories', $business->menu_categories_count],
            ['Menu items', $business->menu_items_count],
            ['Orders', $business->orders_count],
            ['Payment records', $business->payments_count],
            ['Paid sales value', 'GH₵ ' . number_format($sales, 2)],
        ] as [$label, $value])
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card panel h-100"><div class="card-body">
                    <div class="muted-label">{{ $label }}</div>
                    <div class="metric">{{ $value }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-xl-4">
            <div class="card panel h-100"><div class="card-body">
                <h2 class="h5 fw-bold mb-3">Restaurant owner</h2>
                <div class="fw-semibold">{{ $business->owner?->name ?? 'Not assigned' }}</div>
                <div class="text-secondary">{{ $business->owner?->email ?? 'No owner email' }}</div>
                <div class="small text-secondary mt-2">Business approval details
                Business ID: {{ $business->id }}</div>
                @if ($business->approved_at)
                    <div class="small text-secondary">Approved {{ $business->approved_at->format('d M Y H:i') }}</div>
                @endif
                @if ($business->rejection_reason)
                    <div class="alert alert-danger mt-3 mb-0">
                        <strong>Rejection reason:</strong> {{ $business->rejection_reason }}
                    </div>
                @endif
            </div></div>
        </div>
        <div class="col-xl-8">
            <div class="card panel h-100"><div class="card-body">
                <h2 class="h5 fw-bold mb-3">Recent orders</h2>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>Order</th><th>Cashier</th><th>Total</th><th>Payment</th><th>Date</th></tr></thead>
                    <tbody>
                    @forelse ($recentOrders as $order)
                        <tr>
                            <td>{{ $order->order_number }}</td>
                            <td>{{ $order->cashier?->name ?? '—' }}</td>
                            <td>GH₵ {{ number_format((float) $order->total, 2) }}</td>
                            <td>{{ ucfirst($order->payment_status) }}</td>
                            <td>{{ $order->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary">No orders recorded.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div></div>
        </div>
        <div class="col-12">
            <div class="card panel"><div class="card-body">
                <h2 class="h5 fw-bold mb-3">Recent payments</h2>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>Reference</th><th>Order</th><th>Method</th><th>Amount</th><th>Status</th><th>Received by</th><th>Date</th></tr></thead>
                    <tbody>
                    @forelse ($recentPayments as $payment)
                        <tr>
                            <td>{{ $payment->payment_reference ?? '—' }}</td>
                            <td>{{ $payment->order?->order_number ?? '—' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td>
                            <td>GH₵ {{ number_format((float) $payment->amount, 2) }}</td>
                            <td>{{ ucfirst($payment->status) }}</td>
                            <td>{{ $payment->receivedBy?->name ?? '—' }}</td>
                            <td>{{ $payment->paid_at?->format('d M Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary">No payments recorded.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div></div>
        </div>
    </div>
</main>
</body>
</html>
