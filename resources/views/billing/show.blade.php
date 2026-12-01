@extends('layouts.app')

@section('title', 'Invoice ' . $invoice->invoice_number)

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h3 class="mb-1">Invoice details</h3>
            <p class="text-muted mb-0">{{ $invoice->invoice_number }}</p>
        </div>
        <a href="{{ route('billing.invoices') }}" class="btn btn-outline-secondary">Back to invoices</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <strong>Please correct the following:</strong>
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="row g-4">
                <div class="col-md-6">
                    <h5>{{ $business->name }}</h5>
                    <div class="text-muted">Subscription invoice</div>
                    <div class="mt-3"><strong>Invoice:</strong> {{ $invoice->invoice_number }}</div>
                    <div><strong>Issued:</strong> {{ $invoice->issued_at?->format('d M Y') ?? '—' }}</div>
                    <div><strong>Due:</strong> {{ $invoice->due_at?->format('d M Y') ?? '—' }}</div>
                </div>
                <div class="col-md-6 text-md-end">
                    <div class="text-muted">Invoice status</div>
                    <h5>{{ strtoupper($invoice->status) }}</h5>
                    <div class="text-muted">Amount due</div>
                    <h3>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</h3>
                </div>
            </div>

            <hr>

            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Description</th><th>Qty</th><th>Unit amount</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @foreach($invoice->items as $item)
                            <tr>
                                <td>{{ $item->description }}</td>
                                <td>{{ $item->quantity }}</td>
                                <td>{{ $invoice->currency }} {{ number_format((float) $item->unit_amount, 2) }}</td>
                                <td class="text-end">{{ $invoice->currency }} {{ number_format((float) $item->line_total, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><th colspan="3" class="text-end">Subtotal</th><th class="text-end">{{ $invoice->currency }} {{ number_format((float) $invoice->subtotal, 2) }}</th></tr>
                        <tr><th colspan="3" class="text-end">Discount</th><th class="text-end">{{ $invoice->currency }} {{ number_format((float) $invoice->discount, 2) }}</th></tr>
                        <tr><th colspan="3" class="text-end">Total</th><th class="text-end">{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</th></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    @if($invoice->payments->isNotEmpty())
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white"><strong>Payment submissions</strong></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Method</th><th>Reference</th><th>Amount</th><th>Status</th><th>Evidence</th><th>Rejection reason</th></tr></thead>
                    <tbody>
                        @foreach($invoice->payments as $payment)
                            <tr>
                                <td>{{ $payment->submitted_at?->format('d M Y H:i') ?? '—' }}</td>
                                <td>{{ ucwords(str_replace('_', ' ', $payment->payment_method)) }}</td>
                                <td>{{ $payment->payment_reference ?: '—' }}</td>
                                <td>{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                                <td>{{ ucfirst($payment->status) }}</td>
                                <td>
                                    @if($payment->evidence_path)
                                        <a href="{{ route('billing.payments.evidence', $payment->id) }}">Download</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $payment->rejection_reason ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($invoice->status === 'unpaid' && !$hasPendingPayment)
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Submit payment for verification</strong></div>
            <div class="card-body p-4">
                <div class="alert alert-info">
                    Submit the full invoice amount of
                    <strong>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</strong>.
                    Partial payments are not accepted. Your subscription will not activate until EES verifies your payment.
                </div>

                <form method="POST"
                      action="{{ route('billing.payments.store', $invoice->id) }}"
                      enctype="multipart/form-data">
                    @csrf

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Payment method <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select" required>
                                <option value="">Select payment method</option>
                                <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank transfer</option>
                                <option value="mobile_money" @selected(old('payment_method') === 'mobile_money')>Mobile Money</option>
                                <option value="other" @selected(old('payment_method') === 'other')>Other approved method</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Payment reference</label>
                            <input type="text" name="payment_reference" class="form-control"
                                   value="{{ old('payment_reference') }}"
                                   maxlength="255"
                                   placeholder="Transaction ID or bank reference">
                        </div>

                        <div class="col-md-8">
                            <label class="form-label">Payment evidence (optional)</label>
                            <input type="file" name="evidence" class="form-control"
                                   accept=".jpg,.jpeg,.png,.pdf">
                            <small class="text-muted">JPG, PNG or PDF. Maximum 5 MB.</small>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success mt-4"
                            onclick="return confirm('Have you paid the full invoice amount? Submit this payment for EES verification?')">
                        <i class="fas fa-paper-plane me-1"></i> Submit payment
                    </button>
                </form>
            </div>
        </div>
    @elseif($hasPendingPayment)
        <div class="alert alert-warning">
            A payment has already been submitted for this invoice and is awaiting EES verification.
        </div>
    @elseif($invoice->status === 'paid')
        <div class="alert alert-success">This invoice has been paid.</div>
    @endif
</div>
@endsection
