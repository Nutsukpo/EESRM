@extends('layouts.app')

@section('title', 'Subscription Invoices')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">Subscription Invoices</h3>
            <p class="text-muted mb-0">{{ $business->name }}</p>
        </div>
        <a href="{{ route('billing.index') }}" class="btn btn-outline-secondary">Back to billing</a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Invoice number</th>
                        <th>Plan</th>
                        <th>Issued</th>
                        <th>Due</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $invoice)
                        <tr>
                            <td>{{ $invoice->invoice_number }}</td>
                            <td>{{ $invoice->subscription?->plan?->name ?? 'Subscription' }}</td>
                            <td>{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $invoice->due_at?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</td>
                            <td>{{ ucfirst($invoice->status) }}</td>
                            <td class="text-end">
                                <a href="{{ route('billing.invoices.show', $invoice->id) }}" class="btn btn-sm btn-outline-success">Details</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No invoices have been issued.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body">{{ $invoices->links() }}</div>
    </div>
</div>
@endsection
