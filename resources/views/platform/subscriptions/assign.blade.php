<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subscription | {{ $business->name }} | EES Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f3f6f4; color:#26372e; }
        .topbar { background:#173b2d; color:white; }
        .panel { border:0; border-radius:13px; }
        .muted { color:#738178; font-size:13px; }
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
        <a href="{{ route('platform.restaurants.show', $business) }}" class="text-decoration-none">&larr; Back to restaurant</a>
    </div>

    <h1 class="h3 fw-bold">{{ $business->name }} — Subscription</h1>
    <p class="text-secondary">Assign a plan and generate a separate subscription invoice.</p>

    @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>Please review the following:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    @php($subscription = $business->latestSubscription)

    <div class="row g-4">
        <div class="col-xl-5">
            <div class="card panel mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Current subscription</h2>
                    @if ($subscription)
                        <div class="mb-2">
                            <span class="badge text-bg-secondary">{{ ucfirst(str_replace('_', ' ', $subscription->status)) }}</span>
                        </div>
                        <div class="fw-semibold">{{ $subscription->plan?->name ?? 'No paid plan' }}</div>
                        @if ($subscription->amount !== null)
                            <div class="fs-4 fw-bold mt-1">
                                {{ $subscription->currency }} {{ number_format((float) $subscription->amount, 2) }}
                                <span class="fs-6 fw-normal text-secondary">/ {{ $subscription->billing_interval }}</span>
                            </div>
                        @endif
                        @if ($subscription->isGrandfathered())
                            <div class="alert alert-success mt-3 mb-0">
                                This restaurant is grandfathered and is not to be charged.
                                <div class="small mt-1">{{ $subscription->grandfathered_reason }}</div>
                            </div>
                        @endif
                    @else
                        <p class="text-secondary mb-0">No subscription record found.</p>
                    @endif
                </div>
            </div>

            <div class="card panel">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Assign a plan</h2>
                    <p class="muted">Only active GHS prices are available. An invoice will be generated for the full amount.</p>

                    <form method="POST" action="{{ route('platform.subscriptions.store', $business) }}">
                        @csrf
                        <div class="mb-3">
                            <label for="plan_price_id" class="form-label">Plan and billing interval</label>
                            <select name="plan_price_id" id="plan_price_id" class="form-select" required>
                                <option value="">Choose a plan</option>
                                @foreach ($prices as $price)
                                    <option value="{{ $price->id }}" @selected(old('plan_price_id') == $price->id)>
                                        {{ $price->plan->name }} — {{ ucfirst($price->billing_interval) }} —
                                        {{ $price->currency }} {{ number_format((float) $price->amount, 2) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="reason" class="form-label">Reason for assignment</label>
                            <textarea name="reason" id="reason" rows="4" maxlength="3000"
                                      class="form-control" required
                                      placeholder="Record why this subscription is being assigned.">{{ old('reason') }}</textarea>
                        </div>
                        <button class="btn btn-success w-100"
                                @disabled($business->status !== 'active' || ($subscription && in_array($subscription->status, ['grandfathered','pending_payment','active','grace_period','suspended'], true)))>
                            Assign plan and generate invoice
                        </button>
                    </form>
                    @if ($business->status !== 'active')
                        <div class="alert alert-warning mt-3 mb-0">Only approved, active restaurants can be assigned a subscription.</div>
                    @elseif ($subscription && in_array($subscription->status, ['grandfathered','pending_payment','active','grace_period','suspended'], true))
                        <div class="alert alert-info mt-3 mb-0">
                            A new plan cannot be assigned while the current subscription is {{ str_replace('_', ' ', $subscription->status) }}.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card panel">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Subscription invoices</h2>
                    @if ($subscription && $subscription->invoices->isNotEmpty())
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Issued</th></tr></thead>
                                <tbody>
                                @foreach ($subscription->invoices as $invoice)
                                    <tr>
                                        <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                                        <td>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</td>
                                        <td><span class="badge {{ $invoice->status === 'paid' ? 'text-bg-success' : 'text-bg-warning' }}">{{ ucfirst($invoice->status) }}</span></td>
                                        <td>{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-secondary mb-0">No invoices are available for the current subscription.</p>
                    @endif
                    <div class="alert alert-light border mt-3 mb-0">
                        <strong>Payment activation rule:</strong> Assigning a plan and generating an invoice does not activate the subscription.
                        Activation will occur only after an EES administrator verifies the restaurant's full payment.
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>
