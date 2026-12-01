<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionInvoiceItem;
use App\Models\SubscriptionPlanPrice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function create(Business $business): View
    {
        $business->load([
            'latestSubscription.plan',
            'latestSubscription.planPrice',
            'latestSubscription.invoices' => fn ($query) => $query->latest(),
        ]);

        $prices = SubscriptionPlanPrice::query()
            ->with('plan')
            ->where('currency', 'GHS')
            ->where('is_active', true)
            ->whereHas('plan', fn ($query) => $query->where('is_active', true))
            ->orderBy('plan_id')
            ->orderByRaw("CASE WHEN billing_interval = 'monthly' THEN 1 ELSE 2 END")
            ->get();

        return view('platform.subscriptions.assign', compact('business', 'prices'));
    }

    public function store(Request $request, Business $business): RedirectResponse
    {
        $validated = $request->validate([
            'plan_price_id' => [
                'required',
                'integer',
                'exists:subscription_plan_prices,id',
            ],
            'reason' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        $result = DB::transaction(function () use ($business, $validated) {
            $lockedBusiness = Business::query()
                ->whereKey($business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBusiness->status !== 'active') {
                throw ValidationException::withMessages([
                    'plan_price_id' => 'A subscription can only be assigned to an approved, active restaurant.',
                ]);
            }

            $latest = Subscription::query()
                ->where('business_id', $lockedBusiness->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($latest && in_array($latest->status, [
                'grandfathered',
                'pending_payment',
                'active',
                'grace_period',
                'suspended',
            ], true)) {
                throw ValidationException::withMessages([
                    'plan_price_id' => $latest->status === 'grandfathered'
                        ? 'This restaurant is grandfathered and must not be charged.'
                        : 'This restaurant already has a subscription that must be resolved before another plan can be assigned.',
                ]);
            }

            $price = SubscriptionPlanPrice::query()
                ->with('plan')
                ->whereKey($validated['plan_price_id'])
                ->where('currency', 'GHS')
                ->where('is_active', true)
                ->whereHas('plan', fn ($query) => $query->where('is_active', true))
                ->firstOrFail();

            if (! in_array($price->billing_interval, ['monthly', 'annual'], true)) {
                throw ValidationException::withMessages([
                    'plan_price_id' => 'The selected billing interval is not supported.',
                ]);
            }

            $amount = (float) $price->amount;

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'plan_price_id' => 'The selected plan price is invalid.',
                ]);
            }

            $subscription = Subscription::create([
                'business_id' => $lockedBusiness->id,
                'plan_id' => $price->plan_id,
                'plan_price_id' => $price->id,
                'status' => 'pending_payment',
                'currency' => $price->currency,
                'amount' => $price->amount,
                'billing_interval' => $price->billing_interval,
                'created_by' => auth()->id(),
            ]);

            $invoice = SubscriptionInvoice::create([
                'business_id' => $lockedBusiness->id,
                'subscription_id' => $subscription->id,
                'invoice_number' => $this->invoiceNumber(),
                'currency' => $price->currency,
                'subtotal' => $amount,
                'discount' => 0,
                'total' => $amount,
                'issued_at' => now(),
                'status' => 'unpaid',
                'notes' => $validated['reason'],
            ]);

            SubscriptionInvoiceItem::create([
                'invoice_id' => $invoice->id,
                'description' => sprintf(
                    '%s subscription — %s billing',
                    $price->plan->name,
                    ucfirst($price->billing_interval)
                ),
                'quantity' => 1,
                'unit_amount' => $amount,
                'line_total' => $amount,
            ]);

            $snapshot = [
                'plan' => $price->plan->name,
                'plan_id' => $price->plan_id,
                'plan_price_id' => $price->id,
                'currency' => $price->currency,
                'amount' => number_format($amount, 2, '.', ''),
                'billing_interval' => $price->billing_interval,
                'status' => 'pending_payment',
                'invoice_number' => $invoice->invoice_number,
                'reason' => $validated['reason'],
            ];

            SubscriptionEvent::create([
                'subscription_id' => $subscription->id,
                'business_id' => $lockedBusiness->id,
                'user_id' => auth()->id(),
                'action' => 'subscription_assigned',
                'description' => 'EES administrator assigned a subscription plan and generated an invoice.',
                'old_values' => $latest ? [
                    'previous_subscription_id' => $latest->id,
                    'previous_status' => $latest->status,
                ] : null,
                'new_values' => $snapshot,
            ]);

            AuditLog::create([
                'business_id' => $lockedBusiness->id,
                'user_id' => auth()->id(),
                'action' => 'platform_subscription_assigned',
                'auditable_type' => $subscription->getMorphClass(),
                'auditable_id' => $subscription->id,
                'description' => "Assigned {$price->plan->name} ({$price->billing_interval}) to {$lockedBusiness->name}; invoice {$invoice->invoice_number} generated.",
                'old_values' => $latest ? [
                    'previous_subscription_id' => $latest->id,
                    'previous_status' => $latest->status,
                ] : null,
                'new_values' => $snapshot,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 2000),
            ]);

            return [$subscription, $invoice];
        });

        return redirect()
            ->route('platform.subscriptions.assign', $business)
            ->with('success', "Subscription assigned. Invoice {$result[1]->invoice_number} has been generated. The subscription remains pending payment.");
    }

    private function invoiceNumber(): string
    {
        do {
            $number = 'EES-SUB-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8));
        } while (SubscriptionInvoice::where('invoice_number', $number)->exists());

        return $number;
    }
}
