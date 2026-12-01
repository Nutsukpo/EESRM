<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    private function business(Request $request)
    {
        $business = $request->attributes->get('activeBusiness');

        abort_unless($business, 403, 'No active restaurant was selected.');

        abort_unless(
            $request->user()->businessRole((int) $business->id) === 'owner',
            403,
            'Only the restaurant owner can access subscription billing.'
        );

        return $business;
    }

    public function index(Request $request)
    {
        $business = $this->business($request);

        $subscription = $business->subscriptions()
            ->with(['plan', 'planPrice'])
            ->latest('id')
            ->first();

        $invoices = $business->subscriptions()
            ->with(['invoices' => fn ($query) => $query->latest('issued_at')])
            ->latest('id')
            ->get()
            ->pluck('invoices')
            ->flatten()
            ->sortByDesc('issued_at')
            ->take(10);

        $payments = SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->with('invoice')
            ->latest('submitted_at')
            ->take(5)
            ->get();

        return view('billing.index', compact(
            'business',
            'subscription',
            'invoices',
            'payments'
        ));
    }

    public function invoices(Request $request)
    {
        $business = $this->business($request);

        $invoices = SubscriptionInvoice::query()
            ->where('business_id', $business->id)
            ->with(['subscription.plan', 'items'])
            ->latest('issued_at')
            ->paginate(15);

        return view('billing.invoices', compact('business', 'invoices'));
    }

    public function showInvoice(Request $request, int $invoice)
    {
        $business = $this->business($request);

        $invoice = SubscriptionInvoice::query()
            ->where('business_id', $business->id)
            ->with([
                'subscription.plan',
                'items',
                'payments' => fn ($query) => $query->latest(),
            ])
            ->findOrFail($invoice);

        $hasPendingPayment = $invoice->payments
            ->contains(fn ($payment) => $payment->status === 'submitted');

        return view('billing.show', compact(
            'business',
            'invoice',
            'hasPendingPayment'
        ));
    }

    public function submitPayment(Request $request, int $invoice)
    {
        $business = $this->business($request);

        $validated = $request->validate([
            'payment_method' => [
                'required',
                Rule::in(['bank_transfer', 'mobile_money', 'other']),
            ],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'evidence' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
        ]);

        $evidencePath = null;

        if ($request->hasFile('evidence')) {
            $evidencePath = $request->file('evidence')->store(
                'subscription-payment-evidence/' . $business->id,
                'local'
            );

            if (!$evidencePath) {
                return back()
                    ->withInput()
                    ->withErrors(['evidence' => 'The evidence file could not be stored.']);
            }
        }

        try {
            DB::transaction(function () use (
                $business,
                $request,
                $invoice,
                $validated,
                $evidencePath
            ) {
                $lockedInvoice = SubscriptionInvoice::query()
                    ->where('business_id', $business->id)
                    ->whereKey($invoice)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $lockedInvoice->status === 'unpaid',
                    422,
                    'This invoice is not available for payment.'
                );

                $existingPayment = SubscriptionPayment::query()
                    ->where('invoice_id', $lockedInvoice->id)
                    ->whereIn('status', ['submitted', 'verified'])
                    ->lockForUpdate()
                    ->exists();

                abort_if(
                    $existingPayment,
                    422,
                    'A payment for this invoice is already awaiting verification or has been verified.'
                );

                $subscription = $lockedInvoice->subscription()
                    ->lockForUpdate()
                    ->firstOrFail();

                $isRenewal = str_contains(
                    (string) $lockedInvoice->notes,
                    'RENEWAL_PERIOD_END:'
                );

                if ($isRenewal) {
                    abort_unless(
                        in_array($subscription->status, ['active', 'grace_period'], true),
                        422,
                        'This renewal invoice is no longer eligible for payment.'
                    );

                    abort_if(
                        $subscription->cancel_at_period_end,
                        422,
                        'This subscription is scheduled for cancellation and cannot be renewed through this invoice.'
                    );
                } else {
                    abort_unless(
                        $subscription->status === 'pending_payment',
                        422,
                        'This initial invoice is no longer eligible for payment.'
                    );
                }

                $payment = SubscriptionPayment::create([
                    'invoice_id' => $lockedInvoice->id,
                    'business_id' => $business->id,
                    // Always use the invoice amount. Never accept an amount from the browser.
                    'amount' => $lockedInvoice->total,
                    'currency' => $lockedInvoice->currency,
                    'payment_method' => $validated['payment_method'],
                    'payment_reference' => $validated['payment_reference'] ?? null,
                    'evidence_path' => $evidencePath,
                    'status' => 'submitted',
                    'submitted_at' => now(),
                ]);

                SubscriptionEvent::create([
                    'subscription_id' => $subscription->id,
                    'business_id' => $business->id,
                    'user_id' => $request->user()->id,
                    'action' => 'payment_submitted',
                    'description' => 'Restaurant owner submitted a subscription payment for verification.',
                    'new_values' => [
                        'payment_id' => $payment->id,
                        'invoice_id' => $lockedInvoice->id,
                        'invoice_number' => $lockedInvoice->invoice_number,
                        'amount' => $lockedInvoice->total,
                        'currency' => $lockedInvoice->currency,
                        'payment_method' => $payment->payment_method,
                        'payment_reference' => $payment->payment_reference,
                    ],
                ]);

                AuditLog::create([
                    'business_id' => $business->id,
                    'user_id' => $request->user()->id,
                    'action' => 'subscription_payment_submitted',
                    'auditable_type' => SubscriptionPayment::class,
                    'auditable_id' => $payment->id,
                    'description' => 'Subscription payment submitted for EES verification.',
                    'old_values' => null,
                    'new_values' => [
                        'invoice_id' => $lockedInvoice->id,
                        'amount' => $lockedInvoice->total,
                        'currency' => $lockedInvoice->currency,
                        'payment_method' => $payment->payment_method,
                        'status' => 'submitted',
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($evidencePath) {
                Storage::disk('local')->delete($evidencePath);
            }

            throw $exception;
        }

        return redirect()
            ->route('billing.invoices.show', $invoice)
            ->with('success', 'Your payment has been submitted. Your subscription will only be activated after EES verifies the payment.');
    }

    public function cancelSubscription(Request $request)
    {
        $business = $this->business($request);

        DB::transaction(function () use ($business, $request) {
            $subscription = $business->subscriptions()
                ->where('status', 'active')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            abort_unless($subscription, 422, 'Only an active subscription can be scheduled for cancellation.');

            abort_unless(
                $subscription->current_period_end
                    && $subscription->current_period_end->isFuture(),
                422,
                'The subscription has no remaining paid period to cancel.'
            );

            abort_if(
                $subscription->cancel_at_period_end,
                422,
                'This subscription is already scheduled for cancellation.'
            );

            $oldValues = [
                'cancel_at_period_end' => $subscription->cancel_at_period_end,
                'current_period_end' => $subscription->current_period_end->toDateTimeString(),
            ];

            $subscription->update([
                'cancel_at_period_end' => true,
            ]);

            $newValues = [
                'cancel_at_period_end' => true,
                'effective_at' => $subscription->current_period_end->toDateTimeString(),
            ];

            SubscriptionEvent::create([
                'subscription_id' => $subscription->id,
                'business_id' => $business->id,
                'user_id' => $request->user()->id,
                'action' => 'subscription_cancellation_scheduled',
                'description' => 'Restaurant owner scheduled subscription cancellation at the end of the paid period.',
                'old_values' => $oldValues,
                'new_values' => $newValues,
            ]);

            AuditLog::record(
                'subscription_cancellation_scheduled',
                'Restaurant owner scheduled subscription cancellation.',
                $subscription,
                $oldValues,
                $newValues,
                $request->user()->id
            );
        });

        return redirect()
            ->route('billing.index')
            ->with('success', 'Cancellation has been scheduled. Your subscription remains active until the end of the paid period.');
    }

    public function downloadEvidence(Request $request, int $payment)
    {
        $business = $this->business($request);

        $payment = SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->findOrFail($payment);

        abort_unless($payment->evidence_path, 404);

        abort_unless(
            Storage::disk('local')->exists($payment->evidence_path),
            404
        );

        return Storage::disk('local')->download($payment->evidence_path);
    }
}
