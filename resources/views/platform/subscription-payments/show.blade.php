<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Review Subscription Payment | EES Restaurant Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-4">
    <div class="mb-4">
        <a href="{{ route('platform.subscription-payments.index') }}" class="text-decoration-none">
            &larr; Back to subscription payment reviews
        </a>
        <h1 class="h3 fw-bold mt-2 mb-1">Review subscription payment</h1>
        <p class="text-secondary mb-0">
            Payment #{{ $payment->id }} · {{ $payment->business?->name ?? 'Unknown restaurant' }}
        </p>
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

    @php
        $statusClass = match($payment->status) {
            'submitted' => 'text-bg-warning',
            'verified' => 'text-bg-success',
            'rejected' => 'text-bg-danger',
            default => 'text-bg-secondary',
        };
        $invoice = $payment->invoice;
        $subscription = $invoice?->subscription;
    @endphp

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                        <h2 class="h5 fw-bold mb-0">Payment information</h2>
                        <span class="badge {{ $statusClass }}">{{ ucfirst($payment->status) }}</span>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="text-secondary small">Restaurant</div>
                            <div class="fw-semibold">{{ $payment->business?->name ?? '—' }}</div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-secondary small">Invoice number</div>
                            <div class="fw-semibold">{{ $invoice?->invoice_number ?? '—' }}</div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-secondary small">Amount submitted</div>
                            <div class="fs-5 fw-bold">
                                {{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-secondary small">Payment method</div>
                            <div>{{ ucwords(str_replace('_', ' ', $payment->payment_method)) }}</div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-secondary small">Payment reference</div>
                            <div>{{ $payment->payment_reference ?: 'Not supplied' }}</div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-secondary small">Submitted</div>
                            <div>{{ $payment->submitted_at?->format('d M Y, H:i') ?? '—' }}</div>
                        </div>
                        @if($payment->status === 'verified')
                            <div class="col-sm-6">
                                <div class="text-secondary small">Verified by</div>
                                <div>{{ $payment->verifier?->name ?? '—' }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Verified at</div>
                                <div>{{ $payment->verified_at?->format('d M Y, H:i') ?? '—' }}</div>
                            </div>
                        @endif
                        @if($payment->status === 'rejected')
                            <div class="col-12">
                                <div class="text-secondary small">Rejection reason</div>
                                <div class="alert alert-danger mb-0">{{ $payment->rejection_reason }}</div>
                            </div>
                        @endif
                    </div>

                    <hr>
                    <h3 class="h6 fw-bold">Payment evidence</h3>
                    @if($payment->evidence_path)
                        <a href="{{ route('platform.subscription-payments.evidence', $payment) }}"
                           class="btn btn-outline-primary btn-sm">
                            View / download submitted evidence
                        </a>
                    @else
                        <p class="text-secondary mb-0">No evidence file was attached to this submission.</p>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5 fw-bold mb-3">Invoice and subscription</h2>
                    @if($invoice)
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="text-secondary small">Invoice total</div>
                                <div class="fw-semibold">
                                    {{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Invoice status</div>
                                <div>{{ ucfirst($invoice->status) }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Invoice issued</div>
                                <div>{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Invoice due</div>
                                <div>{{ $invoice->due_at?->format('d M Y') ?? '—' }}</div>
                            </div>
                        </div>

                        <hr>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="text-secondary small">Subscription plan</div>
                                <div class="fw-semibold">{{ $subscription?->plan?->name ?? '—' }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Subscription status</div>
                                <div>{{ ucfirst(str_replace('_', ' ', $subscription?->status ?? '—')) }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Billing interval</div>
                                <div>{{ ucfirst($subscription?->billing_interval ?? '—') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-secondary small">Subscription amount</div>
                                <div>
                                    {{ $subscription?->currency ?? '' }}
                                    {{ $subscription ? number_format((float) $subscription->amount, 2) : '—' }}
                                </div>
                            </div>
                        </div>

                        <hr>
                        <h3 class="h6 fw-bold">Invoice items</h3>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Line total</th></tr></thead>
                                <tbody>
                                @forelse($invoice->items as $item)
                                    <tr>
                                        <td>{{ $item->description }}</td>
                                        <td class="text-end">{{ $item->quantity }}</td>
                                        <td class="text-end">
                                            {{ $invoice->currency }} {{ number_format((float) $item->line_total, 2) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-secondary">No invoice items.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-danger mb-0">The invoice associated with this payment could not be found.</p>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h2 class="h5 fw-bold mb-3">Subscription event history</h2>
                    @forelse($subscription?->events ?? [] as $event)
                        <div class="border-start border-3 ps-3 pb-3 mb-3">
                            <div class="fw-semibold">{{ ucwords(str_replace('_', ' ', $event->action)) }}</div>
                            <div>{{ $event->description }}</div>
                            <div class="small text-secondary">
                                {{ $event->user?->name ?? 'System' }} ·
                                {{ $event->created_at?->format('d M Y, H:i') ?? '—' }}
                            </div>
                        </div>
                    @empty
                        <p class="text-secondary mb-0">No subscription events recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5 fw-bold">Administrator decision</h2>
                    @if($payment->status === 'submitted')
                        <p class="text-secondary small">
                            Verify only after confirming the payment was actually received and the full invoice amount was paid.
                            Verification marks the invoice paid and activates the eligible subscription.
                        </p>

                        <form method="POST"
                              action="{{ route('platform.subscription-payments.verify', $payment) }}"
                              onsubmit="return confirm('Confirm that the full payment has been received and verify this subscription payment?');">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-success w-100">
                                Verify payment and activate subscription
                            </button>
                        </form>

                        <hr>
                        <form method="POST"
                              action="{{ route('platform.subscription-payments.reject', $payment) }}"
                              onsubmit="return confirm('Reject this payment submission?');">
                            @csrf
                            @method('PATCH')
                            <label for="rejection_reason" class="form-label fw-semibold">Rejection reason</label>
                            <textarea name="rejection_reason" id="rejection_reason" rows="4"
                                      class="form-control @error('rejection_reason') is-invalid @enderror"
                                      minlength="5" maxlength="3000" required
                                      placeholder="Explain why this payment cannot be verified.">{{ old('rejection_reason') }}</textarea>
                            @error('rejection_reason')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <button type="submit" class="btn btn-outline-danger w-100 mt-3">
                                Reject payment submission
                            </button>
                        </form>
                    @else
                        <div class="alert alert-secondary mb-0">
                            This payment has already been {{ $payment->status }}. No further review action is available.
                        </div>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h2 class="h5 fw-bold mb-3">Related audit history</h2>
                    @forelse($auditLogs as $log)
                        <div class="border-bottom pb-3 mb-3">
                            <div class="fw-semibold">{{ ucwords(str_replace('_', ' ', $log->action)) }}</div>
                            <div class="small">{{ $log->description }}</div>
                            <div class="small text-secondary">
                                {{ $log->user?->name ?? 'System' }} ·
                                {{ $log->created_at?->format('d M Y, H:i') ?? '—' }}
                            </div>
                        </div>
                    @empty
                        <p class="text-secondary mb-0">No related audit entries found.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>
