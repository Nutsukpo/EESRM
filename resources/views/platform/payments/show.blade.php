<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment #{{ $payment->id }} | EES Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
        .metric { color:#173b2d; font-size:27px; font-weight:800; }
        .muted-label { color:#738178; font-size:13px; }
        .table th { color:#64736a; font-size:12px; text-transform:uppercase; }
        pre { white-space:pre-wrap; overflow-wrap:anywhere; margin:0; }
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
        <a href="{{ route('platform.payments.index') }}" class="text-decoration-none">&larr; All payment transactions</a>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Payment transaction #{{ $payment->id }}</h1>
            <div class="text-secondary">{{ $payment->payment_reference ?? 'No payment reference' }}</div>
        </div>
        <span class="badge fs-6 {{ $payment->status === 'completed' ? 'text-bg-success' : ($payment->status === 'pending' ? 'text-bg-warning' : 'text-bg-secondary') }}">
            {{ ucfirst($payment->status) }}
        </span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card panel h-100"><div class="card-body">
                <div class="muted-label">Payment amount</div>
                <div class="metric">GH₵ {{ number_format((float) $payment->amount, 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card panel h-100"><div class="card-body">
                <div class="muted-label">Payment method</div>
                <div class="metric fs-4">{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card panel h-100"><div class="card-body">
                <div class="muted-label">Payment date</div>
                <div class="metric fs-5">{{ $payment->paid_at?->format('d M Y H:i') ?? 'Not recorded' }}</div>
            </div></div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card panel h-100"><div class="card-body">
                <h2 class="h5 fw-bold mb-3">Restaurant</h2>
                <div class="fw-semibold">{{ $payment->business?->name ?? 'Unknown restaurant' }}</div>
                <div class="text-secondary">{{ $payment->business?->email ?? 'No email recorded' }}</div>
                <div class="text-secondary">{{ $payment->business?->phone ?? 'No phone recorded' }}</div>
                <div class="small text-secondary mt-2">Business ID: {{ $payment->business_id ?? '—' }}</div>
            </div></div>
        </div>
        <div class="col-xl-6">
            <div class="card panel h-100"><div class="card-body">
                <h2 class="h5 fw-bold mb-3">Payment and cashier details</h2>
                <div><span class="muted-label">Order:</span> {{ $payment->order?->order_number ?? '—' }}</div>
                <div><span class="muted-label">Received by:</span> {{ $payment->receivedBy?->name ?? '—' }}</div>
                <div><span class="muted-label">Cashier email:</span> {{ $payment->receivedBy?->email ?? '—' }}</div>
                <div><span class="muted-label">Reference:</span> {{ $payment->payment_reference ?? '—' }}</div>
                <div><span class="muted-label">Recorded:</span> {{ $payment->created_at?->format('d M Y H:i:s') ?? '—' }}</div>
            </div></div>
        </div>
    </div>

    @if ($payment->order)
        <div class="card panel mb-4">
            <div class="card-body">
                <h2 class="h5 fw-bold mb-3">Associated order</h2>
                <div class="row g-3 mb-3">
                    <div class="col-md-3"><div class="muted-label">Order number</div><strong>{{ $payment->order->order_number }}</strong></div>
                    <div class="col-md-3"><div class="muted-label">Order status</div><strong>{{ ucfirst($payment->order->status) }}</strong></div>
                    <div class="col-md-3"><div class="muted-label">Payment status</div><strong>{{ ucfirst($payment->order->payment_status) }}</strong></div>
                    <div class="col-md-3"><div class="muted-label">Order total</div><strong>GH₵ {{ number_format((float) $payment->order->total, 2) }}</strong></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Item</th><th>Quantity</th><th>Unit price</th><th>Subtotal</th></tr></thead>
                        <tbody>
                        @forelse ($payment->order->items as $item)
                            <tr>
                                <td>{{ $item->item_name }}</td>
                                <td>{{ $item->quantity }}</td>
                                <td>GH₵ {{ number_format((float) $item->unit_price, 2) }}</td>
                                <td>GH₵ {{ number_format((float) $item->subtotal, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-secondary text-center">No order items found.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card panel">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">Related audit history</h2>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Date</th><th>Action</th><th>Description</th><th>Performed by</th></tr></thead>
                    <tbody>
                    @forelse ($auditLogs as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $log->action)) }}</td>
                            <td>{{ $log->description ?? '—' }}</td>
                            <td>{{ $log->user?->name ?? 'System / unknown user' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary">No related audit records found.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
</body>
</html>
