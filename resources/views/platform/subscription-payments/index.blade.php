<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subscription Payment Reviews | EES Restaurant Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container-fluid px-4 py-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <a href="{{ route('platform.dashboard') }}" class="text-decoration-none">&larr; Platform dashboard</a>
            <h1 class="h3 fw-bold mt-2 mb-1">Subscription payment reviews</h1>
            <p class="text-secondary mb-0">Review owner-submitted payments for EES platform subscriptions.</p>
        </div>
        <a href="{{ route('platform.payments.index') }}" class="btn btn-outline-secondary">
            POS payment transactions
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('platform.subscription-payments.index') }}">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Search</label>
                        <input type="text" name="search" class="form-control"
                               value="{{ $filters['search'] ?? '' }}"
                               placeholder="Restaurant, invoice or reference">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Payment status</label>
                        <select name="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach(['submitted' => 'Submitted', 'verified' => 'Verified', 'rejected' => 'Rejected'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Payment method</label>
                        <select name="method" class="form-select">
                            <option value="">All methods</option>
                            @foreach(['bank_transfer' => 'Bank transfer', 'mobile_money' => 'Mobile Money', 'other' => 'Other'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['method'] ?? '') === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">From</label>
                        <input type="date" name="from" class="form-control"
                               value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">To</label>
                        <input type="date" name="to" class="form-control"
                               value="{{ $filters['to'] ?? '' }}">
                    </div>
                    <div class="col-md-1 d-grid">
                        <button class="btn btn-success">Filter</button>
                    </div>
                    <div class="col-12">
                        <a href="{{ route('platform.subscription-payments.index') }}"
                           class="small text-decoration-none">Clear filters</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0">Payment submissions</h2>
                <span class="text-secondary small">{{ $payments->total() }} record(s)</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                    <tr>
                        <th>Submitted</th>
                        <th>Restaurant</th>
                        <th>Invoice</th>
                        <th>Plan</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($payments as $payment)
                        @php
                            $statusClass = match($payment->status) {
                                'submitted' => 'text-bg-warning',
                                'verified' => 'text-bg-success',
                                'rejected' => 'text-bg-danger',
                                default => 'text-bg-secondary',
                            };
                        @endphp
                        <tr>
                            <td class="text-nowrap">
                                {{ $payment->submitted_at?->format('d M Y, H:i') ?? '—' }}
                            </td>
                            <td class="fw-semibold">
                                {{ $payment->business?->name ?? 'Unknown restaurant' }}
                            </td>
                            <td>{{ $payment->invoice?->invoice_number ?? '—' }}</td>
                            <td>{{ $payment->invoice?->subscription?->plan?->name ?? '—' }}</td>
                            <td class="text-nowrap fw-semibold">
                                {{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}
                            </td>
                            <td>{{ ucwords(str_replace('_', ' ', $payment->payment_method)) }}</td>
                            <td>{{ $payment->payment_reference ?: '—' }}</td>
                            <td><span class="badge {{ $statusClass }}">{{ ucfirst($payment->status) }}</span></td>
                            <td>
                                <a href="{{ route('platform.subscription-payments.show', $payment) }}"
                                   class="btn btn-sm btn-outline-primary">Review</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-secondary py-5">
                                No subscription payment submissions match these filters.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $payments->links() }}
            </div>
        </div>
    </div>
</main>
</body>
</html>
