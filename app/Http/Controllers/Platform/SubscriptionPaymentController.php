<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriptionPaymentController extends Controller
{
    /**
     * List subscription payment submissions.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:submitted,verified,rejected'],
            'method' => ['nullable', 'in:bank_transfer,mobile_money,other'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:150'],
        ]);

        $payments = SubscriptionPayment::query()
            ->with([
                'business',
                'invoice.subscription.plan',
                'verifier',
            ])
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status)
            )
            ->when(
                $filters['method'] ?? null,
                fn ($query, $method) => $query->where('payment_method', $method)
            )
            ->when(
                $filters['from'] ?? null,
                fn ($query, $date) => $query->whereDate('submitted_at', '>=', $date)
            )
            ->when(
                $filters['to'] ?? null,
                fn ($query, $date) => $query->whereDate('submitted_at', '<=', $date)
            )
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery
                        ->where('payment_reference', 'like', "%{$search}%")
                        ->orWhereHas('business', function ($businessQuery) use ($search) {
                            $businessQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('invoice', function ($invoiceQuery) use ($search) {
                            $invoiceQuery->where('invoice_number', 'like', "%{$search}%");
                        });
                });
            })
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        return view('platform.subscription-payments.index', compact(
            'payments',
            'filters'
        ));
    }

    /**
     * Show one subscription payment submission.
     */
    public function show(SubscriptionPayment $payment)
    {
        $payment->load([
            'business',
            'invoice.items',
            'invoice.subscription.plan',
            'invoice.subscription.events.user',
            'verifier',
        ]);

        abort_unless($payment->invoice, 404);

        $auditLogs = AuditLog::query()
            ->where(function ($query) use ($payment) {
                $query
                    ->where(function ($subQuery) use ($payment) {
                        $subQuery
                            ->where('auditable_type', $payment->getMorphClass())
                            ->where('auditable_id', $payment->id);
                    })
                    ->orWhere(function ($subQuery) use ($payment) {
                        $subQuery
                            ->where(
                                'auditable_type',
                                $payment->invoice->getMorphClass()
                            )
                            ->where('auditable_id', $payment->invoice->id);
                    });
            })
            ->with('user')
            ->latest()
            ->get();

        return view('platform.subscription-payments.show', compact(
            'payment',
            'auditLogs'
        ));
    }

    /**
     * Download private payment evidence.
     */
    public function evidence(SubscriptionPayment $payment): StreamedResponse
    {
        $path = $payment->evidence_path;

        abort_unless(
            is_string($path)
            && str_starts_with($path, 'subscription-payment-evidence/'),
            404
        );

        $disk = Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        return $disk->download($path);
    }

    /**
     * Verify a submitted payment and activate its eligible subscription.
     */
    public function verify(SubscriptionPayment $payment)
    {
        DB::transaction(function () use ($payment) {
            $lockedPayment = SubscriptionPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'payment' => 'Only submitted payments can be verified.',
                ]);
            }

            $invoice = $lockedPayment->invoice()
                ->lockForUpdate()
                ->firstOrFail();

            $subscription = $invoice->subscription()
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedPayment->business_id !== $invoice->business_id
                || $invoice->business_id !== $subscription->business_id
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'The payment, invoice and subscription business records do not match.',
                ]);
            }

            if ($invoice->status !== 'unpaid') {
                throw ValidationException::withMessages([
                    'payment' => 'This invoice is no longer unpaid.',
                ]);
            }

            $isRenewal = str_contains(
                (string) $invoice->notes,
                'RENEWAL_PERIOD_END:'
            );

            if ($isRenewal) {
                if (! in_array($subscription->status, ['active', 'grace_period'], true)) {
                    throw ValidationException::withMessages([
                        'payment' => 'Renewal verification is only allowed for active or grace-period subscriptions.',
                    ]);
                }

                if ($subscription->cancel_at_period_end) {
                    throw ValidationException::withMessages([
                        'payment' => 'This subscription is scheduled for cancellation.',
                    ]);
                }
            } elseif ($subscription->status !== 'pending_payment') {
                throw ValidationException::withMessages([
                    'payment' => 'This initial subscription is not awaiting payment.',
                ]);
            }

            $paymentCents = (int) round(((float) $lockedPayment->amount) * 100);
            $invoiceCents = (int) round(((float) $invoice->total) * 100);

            if ($paymentCents !== $invoiceCents) {
                throw ValidationException::withMessages([
                    'payment' => 'The submitted payment does not equal the full invoice amount.',
                ]);
            }

            if (
                strtoupper($lockedPayment->currency) !== strtoupper($invoice->currency)
                || strtoupper($invoice->currency) !== strtoupper($subscription->currency)
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'The payment, invoice and subscription currencies do not match.',
                ]);
            }

            $anotherVerifiedPayment = $invoice->payments()
                ->where('status', 'verified')
                ->whereKeyNot($lockedPayment->id)
                ->exists();

            if ($anotherVerifiedPayment) {
                throw ValidationException::withMessages([
                    'payment' => 'Another payment has already been verified for this invoice.',
                ]);
            }

            if (! in_array($subscription->billing_interval, ['monthly', 'annual', 'yearly'], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'The subscription billing interval is invalid.',
                ]);
            }

            $now = now();

            $oldPayment = [
                'status' => $lockedPayment->status,
                'verified_by' => $lockedPayment->verified_by,
                'verified_at' => $lockedPayment->verified_at,
            ];

            $oldInvoice = [
                'status' => $invoice->status,
                'paid_at' => $invoice->paid_at,
            ];

            $oldSubscription = [
                'status' => $subscription->status,
                'starts_at' => $subscription->starts_at?->toDateTimeString(),
                'current_period_start' => $subscription->current_period_start?->toDateTimeString(),
                'current_period_end' => $subscription->current_period_end?->toDateTimeString(),
                'grace_ends_at' => $subscription->grace_ends_at?->toDateTimeString(),
            ];

            if ($isRenewal) {
                $previousPeriodEnd = $subscription->current_period_end;

                if (! $previousPeriodEnd) {
                    throw ValidationException::withMessages([
                        'payment' => 'The subscription has no current period end to renew from.',
                    ]);
                }

                // The invoice must belong to the subscription's current period.
                $expectedMarker = 'RENEWAL_PERIOD_END:' . $previousPeriodEnd->toDateTimeString();

                if (! str_contains((string) $invoice->notes, $expectedMarker)) {
                    throw ValidationException::withMessages([
                        'payment' => 'This renewal invoice belongs to an outdated subscription period.',
                    ]);
                }

                // Early payment preserves the original period start.
                // Grace-period payment starts the renewed period at the previous period end.
                $newPeriodStart = $subscription->status === 'grace_period'
                    ? $previousPeriodEnd->copy()
                    : ($subscription->current_period_start?->copy() ?? $previousPeriodEnd->copy());

                // Both cases extend from the previous paid-period end.
                $newPeriodEnd = match ($subscription->billing_interval) {
                    'monthly' => $previousPeriodEnd->copy()->addMonth(),
                    'annual', 'yearly' => $previousPeriodEnd->copy()->addYear(),
                };

                $newStatus = 'active';
                $eventAction = 'subscription_renewed';
                $eventDescription = 'Subscription renewed after EES verified the full renewal invoice payment.';
                $successMessage = 'Renewal payment verified and subscription period extended successfully.';
            } else {
                $newPeriodStart = $now->copy();
                $newPeriodEnd = match ($subscription->billing_interval) {
                    'monthly' => $newPeriodStart->copy()->addMonth(),
                    'annual', 'yearly' => $newPeriodStart->copy()->addYear(),
                };

                $newStatus = 'active';
                $eventAction = 'subscription_activated';
                $eventDescription = 'Subscription activated following verified full invoice payment.';
                $successMessage = 'Payment verified and subscription activated successfully.';
            }

            $lockedPayment->update([
                'status' => 'verified',
                'verified_by' => auth()->id(),
                'verified_at' => $now,
                'rejection_reason' => null,
            ]);

            $invoice->update([
                'status' => 'paid',
                'paid_at' => $now,
            ]);

            $subscription->update([
                'status' => $newStatus,
                'starts_at' => $subscription->starts_at ?? $now,
                'current_period_start' => $newPeriodStart,
                'current_period_end' => $newPeriodEnd,
                'grace_ends_at' => null,
                'cancel_at_period_end' => false,
                'cancelled_at' => null,
            ]);

            SubscriptionEvent::create([
                'subscription_id' => $subscription->id,
                'business_id' => $subscription->business_id,
                'user_id' => auth()->id(),
                'action' => 'payment_verified',
                'description' => 'Subscription payment verified by EES Platform Administration.',
                'old_values' => $oldPayment,
                'new_values' => [
                    'payment_id' => $lockedPayment->id,
                    'status' => 'verified',
                    'verified_by' => auth()->id(),
                    'verified_at' => $now->toDateTimeString(),
                ],
            ]);

            SubscriptionEvent::create([
                'subscription_id' => $subscription->id,
                'business_id' => $subscription->business_id,
                'user_id' => auth()->id(),
                'action' => $eventAction,
                'description' => $eventDescription,
                'old_values' => $oldSubscription,
                'new_values' => [
                    'status' => $newStatus,
                    'current_period_start' => $newPeriodStart->toDateTimeString(),
                    'current_period_end' => $newPeriodEnd->toDateTimeString(),
                    'invoice_id' => $invoice->id,
                ],
            ]);

            AuditLog::record(
                'subscription_payment_verified',
                'Verified subscription payment for invoice ' . $invoice->invoice_number,
                $lockedPayment,
                $oldPayment,
                [
                    'status' => 'verified',
                    'invoice_status' => 'paid',
                    'subscription_status' => $newStatus,
                    'amount' => $lockedPayment->amount,
                    'currency' => $lockedPayment->currency,
                ]
            );

            AuditLog::record(
                $eventAction,
                $eventDescription,
                $subscription,
                $oldSubscription,
                [
                    'status' => $newStatus,
                    'current_period_start' => $newPeriodStart->toDateTimeString(),
                    'current_period_end' => $newPeriodEnd->toDateTimeString(),
                    'invoice_id' => $invoice->id,
                ]
            );
        });

        $isRenewal = str_contains(
            (string) $payment->invoice?->notes,
            'RENEWAL_PERIOD_END:'
        );

        return redirect()
            ->route('platform.subscription-payments.show', $payment)
            ->with(
                'success',
                $isRenewal
                    ? 'Renewal payment verified and subscription period extended successfully.'
                    : 'Payment verified and subscription activated successfully.'
            );
    }

    /**
     * Reject a submitted payment without activating the subscription.
     */
    public function reject(Request $request, SubscriptionPayment $payment)
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        DB::transaction(function () use ($payment, $validated) {
            $lockedPayment = SubscriptionPayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'payment' => 'Only submitted payments can be rejected.',
                ]);
            }

            $invoice = $lockedPayment->invoice()
                ->lockForUpdate()
                ->firstOrFail();

            $subscription = $invoice->subscription()
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedPayment->business_id !== $invoice->business_id
                || $invoice->business_id !== $subscription->business_id
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'The payment, invoice and subscription business records do not match.',
                ]);
            }

            $isRenewal = str_contains(
                (string) $invoice->notes,
                'RENEWAL_PERIOD_END:'
            );

            $eligibleSubscriptionStatus = $isRenewal
                ? in_array($subscription->status, ['active', 'grace_period'], true)
                : $subscription->status === 'pending_payment';

            if (
                $invoice->status !== 'unpaid'
                || ! $eligibleSubscriptionStatus
            ) {
                throw ValidationException::withMessages([
                    'payment' => 'This payment can no longer be rejected because its invoice or subscription has changed.',
                ]);
            }

            if ($isRenewal) {
                $previousPeriodEnd = $subscription->current_period_end;

                if (! $previousPeriodEnd) {
                    throw ValidationException::withMessages([
                        'payment' => 'The subscription has no current period end to validate this renewal against.',
                    ]);
                }

                $expectedMarker = 'RENEWAL_PERIOD_END:' . $previousPeriodEnd->toDateTimeString();

                if (! str_contains((string) $invoice->notes, $expectedMarker)) {
                    throw ValidationException::withMessages([
                        'payment' => 'This renewal invoice belongs to an outdated subscription period.',
                    ]);
                }
            }

            $oldValues = [
                'status' => $lockedPayment->status,
                'rejection_reason' => $lockedPayment->rejection_reason,
            ];

            $lockedPayment->update([
                'status' => 'rejected',
                'rejection_reason' => $validated['rejection_reason'],
            ]);

            SubscriptionEvent::create([
                'subscription_id' => $subscription->id,
                'business_id' => $subscription->business_id,
                'user_id' => auth()->id(),
                'action' => 'payment_rejected',
                'description' => 'Subscription payment rejected by EES Platform Administration.',
                'old_values' => $oldValues,
                'new_values' => [
                    'payment_id' => $lockedPayment->id,
                    'status' => 'rejected',
                    'rejection_reason' => $validated['rejection_reason'],
                ],
            ]);

            AuditLog::record(
                'subscription_payment_rejected',
                'Rejected subscription payment for invoice ' . $invoice->invoice_number,
                $lockedPayment,
                $oldValues,
                [
                    'status' => 'rejected',
                    'rejection_reason' => $validated['rejection_reason'],
                ]
            );
        });

        return redirect()
            ->route('platform.subscription-payments.show', $payment)
            ->with('success', 'Payment rejected. The invoice remains unpaid. The owner may correct the payment and resubmit it while the invoice remains eligible.');
    }
}
