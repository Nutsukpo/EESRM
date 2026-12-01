@extends('layouts.app')

@section('title', 'Subscription Billing')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h3 class="mb-1">Subscription Billing</h3>
            <p class="text-muted mb-0">{{ $business->name }}</p>
        </div>
        <a href="{{ route('billing.invoices') }}" class="btn btn-outline-success">
            <i class="fas fa-file-invoice me-1"></i> All invoices
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <h5 class="mb-3">Current subscription</h5>

            @if(!$subscription)
                <p class="text-muted mb-0">No subscription record is available for this restaurant yet. Please contact EES Technologies Ghana.</p>
            @elseif($subscription->status === 'grandfathered')
                <span class="badge bg-success mb-2">Grandfathered access</span>
                <h4 class="mb-2">No subscription payment required</h4>
                <p class="text-muted mb-0">{{ $subscription->grandfathered_reason }}</p>
            @else
                <div class="row g-3">
                    <div class="col-md-4">
                        <small class="text-muted d-block">Plan</small>
                        <strong>{{ $subscription->plan?->name ?? 'Plan pending' }}</strong>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted d-block">Subscription status</small>
                        <strong>{{ ucwords(str_replace('_', ' ', $subscription->status)) }}</strong>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted d-block">Price</small>
                        <strong>
                            {{ $subscription->currency }}
                            {{ number_format((float) $subscription->amount, 2) }}
                            @if($subscription->billing_interval)
                                / {{ $subscription->billing_interval }}
                            @endif
                        </strong>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted d-block">Period starts</small>
                        <strong>{{ $subscription->current_period_start?->format('d M Y') ?? 'Not activated' }}</strong>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted d-block">Period ends</small>
                        <strong>{{ $subscription->current_period_end?->format('d M Y') ?? 'Not activated' }}</strong>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Recent invoices</strong>
            <a href="{{ route('billing.invoices') }}">View all</a>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Invoice</th>
                        <th>Date issued</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $invoice)
                        <tr>
                            <td>{{ $invoice->invoice_number }}</td>
                            <td>{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</td>
                            <td>{{ ucfirst($invoice->status) }}</td>
                            <td class="text-end">
                                <a href="{{ route('billing.invoices.show', $invoice->id) }}" class="btn btn-sm btn-outline-success">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No subscription invoices found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Recent payment submissions</strong></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Invoice</th><th>Submitted</th><th>Amount</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr>
                            <td>{{ $payment->invoice?->invoice_number ?? '—' }}</td>
                            <td>{{ $payment->submitted_at?->format('d M Y H:i') ?? '—' }}</td>
                            <td>{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                            <td>{{ ucfirst($payment->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No payment submissions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
