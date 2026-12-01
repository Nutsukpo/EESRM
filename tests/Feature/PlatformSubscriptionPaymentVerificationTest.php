<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformSubscriptionPaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'platform_admin',
            'is_active' => true,
        ]);
    }

    private function owner(): User
    {
        return User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
        ]);
    }

    private function business(User $owner, string $name = 'Subscription Review Restaurant'): Business
    {
        return Business::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'email' => uniqid() . '@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
    }

    private function subscription(Business $business, string $interval = 'monthly'): Subscription
    {
        return Subscription::create([
            'business_id' => $business->id,
            'status' => 'pending_payment',
            'currency' => 'GHS',
            'amount' => $interval === 'annual' ? 1000 : 100,
            'billing_interval' => $interval,
        ]);
    }

    private function invoice(
        Business $business,
        ?Subscription $subscription = null,
        array $overrides = []
    ): SubscriptionInvoice {
        $subscription ??= $this->subscription($business);

        return SubscriptionInvoice::create(array_merge([
            'business_id' => $business->id,
            'subscription_id' => $subscription->id,
            'invoice_number' => 'SUB-' . strtoupper(uniqid()),
            'currency' => 'GHS',
            'subtotal' => $subscription->amount,
            'discount' => 0,
            'total' => $subscription->amount,
            'issued_at' => now(),
            'due_at' => now()->addDays(7),
            'status' => 'unpaid',
        ], $overrides));
    }

    private function subscriptionPayment(
        SubscriptionInvoice $invoice,
        array $overrides = []
    ): SubscriptionPayment {
        return SubscriptionPayment::create(array_merge([
            'invoice_id' => $invoice->id,
            'business_id' => $invoice->business_id,
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'payment_method' => 'mobile_money',
            'payment_reference' => 'MOMO-' . strtoupper(uniqid()),
            'status' => 'submitted',
            'submitted_at' => now(),
        ], $overrides));
    }

    public function test_platform_admin_can_view_subscription_payment_queue_and_details(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $invoice = $this->invoice($business);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->get(route('platform.subscription-payments.index'))
            ->assertOk()
            ->assertSee($business->name)
            ->assertSee($invoice->invoice_number)
            ->assertSee('Subscription payment reviews');

        $this->get(route('platform.subscription-payments.show', $payment))
            ->assertOk()
            ->assertSee($business->name)
            ->assertSee($invoice->invoice_number)
            ->assertSee('Verify payment and activate subscription')
            ->assertSee('Reject payment submission');
    }

    public function test_platform_admin_can_filter_subscription_payment_queue(): void
    {
        $admin = $this->admin();

        $ownerA = $this->owner();
        $businessA = $this->business($ownerA, 'Alpha Subscription Restaurant');
        $invoiceA = $this->invoice($businessA);
        $matching = $this->subscriptionPayment($invoiceA, [
            'payment_method' => 'mobile_money',
            'payment_reference' => 'MATCH-REFERENCE-123',
        ]);

        $ownerB = $this->owner();
        $businessB = $this->business($ownerB, 'Beta Subscription Restaurant');
        $invoiceB = $this->invoice($businessB);
        $this->subscriptionPayment($invoiceB, [
            'payment_method' => 'bank_transfer',
        ]);

        $this->actingAs($admin)
            ->get(route('platform.subscription-payments.index', [
                'status' => 'submitted',
                'method' => 'mobile_money',
                'search' => 'MATCH-REFERENCE-123',
            ]))
            ->assertOk()
            ->assertViewHas('payments', function ($payments) use ($matching) {
                return $payments->total() === 1
                    && $payments->getCollection()->first()->id === $matching->id;
            });
    }

    public function test_restaurant_owner_and_guest_cannot_access_platform_subscription_payment_reviews(): void
    {
        $owner = $this->owner();
        $business = $this->business($owner);
        $invoice = $this->invoice($business);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($owner)
            ->get(route('platform.subscription-payments.index'))
            ->assertForbidden();

        $this->get(route('platform.subscription-payments.show', $payment))
            ->assertForbidden();

        $this->patch(route('platform.subscription-payments.verify', $payment))
            ->assertForbidden();

        // Clear the authenticated owner before testing guest access.
        \Illuminate\Support\Facades\Auth::logout();

        $this->get(route('platform.subscription-payments.index'))
            ->assertRedirect(route('login'));

        $this->get(route('platform.subscription-payments.show', $payment))
            ->assertRedirect(route('login'));

        $this->patch(route('platform.subscription-payments.verify', $payment))
            ->assertRedirect(route('login'));
    }

    public function test_platform_admin_can_download_private_subscription_payment_evidence(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $invoice = $this->invoice($business);

        $path = 'subscription-payment-evidence/' . $business->id . '/receipt.pdf';
        Storage::disk('local')->put($path, 'private subscription payment evidence');

        $payment = $this->subscriptionPayment($invoice, [
            'evidence_path' => $path,
        ]);

        $this->actingAs($admin)
            ->get(route('platform.subscription-payments.evidence', $payment))
            ->assertOk();
    }

    public function test_verifying_full_monthly_payment_marks_invoice_paid_and_activates_subscription_without_changing_pos_records(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $subscription = $this->subscription($business, 'monthly');
        $invoice = $this->invoice($business, $subscription);
        $payment = $this->subscriptionPayment($invoice);

        // An unrelated cash-and-carry sale must remain unchanged.
        $cashier = User::factory()->create([
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $order = Order::create([
            'business_id' => $business->id,
            'order_number' => 'POS-' . strtoupper(uniqid()),
            'cashier_id' => $cashier->id,
            'order_type' => 'takeaway',
            'status' => 'pending',
            'payment_status' => 'paid',
            'subtotal' => 75,
            'discount' => 0,
            'tax' => 0,
            'total' => 75,
        ]);

        $posPayment = Payment::create([
            'business_id' => $business->id,
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => 75,
            'status' => 'completed',
            'payment_reference' => 'POS-CASH-TEST',
            'received_by' => $cashier->id,
            'paid_at' => now(),
            'metadata' => [],
        ]);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertRedirect(route('platform.subscription-payments.show', $payment))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $payment->id,
            'status' => 'verified',
            'verified_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'paid',
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'active',
        ]);

        $this->assertNotNull($subscription->fresh()->current_period_start);
        $this->assertNotNull($subscription->fresh()->current_period_end);
        $this->assertSame(
            'monthly',
            $subscription->fresh()->billing_interval
        );

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'payment_verified',
            'user_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_activated',
            'user_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription_payment_verified',
            'auditable_type' => $payment->getMorphClass(),
            'auditable_id' => $payment->id,
        ]);

        // POS order/payment state and values are not modified by subscription verification.
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
            'payment_status' => 'paid',
            'total' => 75,
        ]);

        $this->assertDatabaseHas('payments', [
            'id' => $posPayment->id,
            'status' => 'completed',
            'amount' => 75,
            'method' => 'cash',
        ]);
    }

    public function test_verifying_annual_payment_sets_one_year_subscription_period(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);

        $subscription = $this->subscription($business, 'annual');
        $invoice = $this->invoice($business, $subscription);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertRedirect();

        $fresh = $subscription->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertSame('annual', $fresh->billing_interval);
        $this->assertTrue(
            $fresh->current_period_end->equalTo(
                $fresh->current_period_start->copy()->addYear()
            )
        );
    }

    public function test_rejecting_payment_requires_reason_and_does_not_activate_subscription(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $subscription = $this->subscription($business);
        $invoice = $this->invoice($business, $subscription);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.reject', $payment), [
                'rejection_reason' => ' ',
            ])
            ->assertSessionHasErrors('rejection_reason');

        $reason = 'The submitted payment reference could not be confirmed.';

        $this->patch(route('platform.subscription-payments.reject', $payment), [
            'rejection_reason' => $reason,
        ])
            ->assertRedirect(route('platform.subscription-payments.show', $payment))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $payment->id,
            'status' => 'rejected',
            'rejection_reason' => $reason,
        ]);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'unpaid',
            'paid_at' => null,
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'pending_payment',
            'current_period_start' => null,
            'current_period_end' => null,
        ]);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'payment_rejected',
            'user_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription_payment_rejected',
            'auditable_type' => $payment->getMorphClass(),
            'auditable_id' => $payment->id,
        ]);
    }

    public function test_payment_with_amount_different_from_full_invoice_total_cannot_be_verified(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $subscription = $this->subscription($business);
        $invoice = $this->invoice($business, $subscription);

        $payment = $this->subscriptionPayment($invoice, [
            'amount' => 99.99,
        ]);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertSessionHasErrors('payment');

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $payment->id,
            'status' => 'submitted',
        ]);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'unpaid',
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'pending_payment',
        ]);
    }

    public function test_already_processed_payment_cannot_be_verified_or_rejected_again(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $subscription = $this->subscription($business);
        $invoice = $this->invoice($business, $subscription);

        $payment = $this->subscriptionPayment($invoice, [
            'status' => 'rejected',
            'rejection_reason' => 'Previous submission rejected.',
        ]);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertSessionHasErrors('payment');

        $this->patch(route('platform.subscription-payments.reject', $payment), [
            'rejection_reason' => 'Trying to reject it again.',
        ])->assertSessionHasErrors('payment');

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'pending_payment',
        ]);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'unpaid',
        ]);
    }

    public function test_early_monthly_renewal_preserves_original_period_start(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $periodStart = now()->subDays(20);
        $periodEnd = now()->addDays(10);

        $subscription = $this->subscription($business, 'monthly');
        $subscription->update([
            'status' => 'active',
            'current_period_start' => $periodStart,
            'current_period_end' => $periodEnd,
        ]);

        $invoice = $this->invoice($business, $subscription, [
            'notes' => 'Subscription renewal invoice. RENEWAL_PERIOD_END:' . $periodEnd->toDateTimeString(),
        ]);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $subscription->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertSame($periodStart->toDateTimeString(), $fresh->current_period_start->toDateTimeString());
        $this->assertSame(
            $periodEnd->copy()->addMonth()->toDateTimeString(),
            $fresh->current_period_end->toDateTimeString()
        );
        $this->assertNull($fresh->grace_ends_at);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_renewed',
        ]);
    }

    public function test_early_annual_renewal_preserves_original_period_start_and_extends_one_year(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $periodStart = now()->subMonths(11);
        $periodEnd = now()->addDays(10);

        $subscription = $this->subscription($business, 'annual');
        $subscription->update([
            'status' => 'active',
            'current_period_start' => $periodStart,
            'current_period_end' => $periodEnd,
        ]);

        $invoice = $this->invoice($business, $subscription, [
            'notes' => 'Subscription renewal invoice. RENEWAL_PERIOD_END:' . $periodEnd->toDateTimeString(),
        ]);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $subscription->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertSame($periodStart->toDateTimeString(), $fresh->current_period_start->toDateTimeString());
        $this->assertSame(
            $periodEnd->copy()->addYear()->toDateTimeString(),
            $fresh->current_period_end->toDateTimeString()
        );
    }

    public function test_grace_period_renewal_reactivates_subscription_from_previous_period_end(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $periodEnd = now()->subDays(2);

        $subscription = $this->subscription($business, 'annual');
        $subscription->update([
            'status' => 'grace_period',
            'current_period_start' => $periodEnd->copy()->subYear(),
            'current_period_end' => $periodEnd,
            'grace_ends_at' => now()->addDays(5),
        ]);

        $invoice = $this->invoice($business, $subscription, [
            'notes' => 'Subscription renewal invoice. RENEWAL_PERIOD_END:' . $periodEnd->toDateTimeString(),
        ]);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $subscription->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertSame($periodEnd->toDateTimeString(), $fresh->current_period_start->toDateTimeString());
        $this->assertSame(
            $periodEnd->copy()->addYear()->toDateTimeString(),
            $fresh->current_period_end->toDateTimeString()
        );
        $this->assertNull($fresh->grace_ends_at);
    }

    public function test_stale_renewal_invoice_cannot_be_verified_or_rejected(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner);
        $currentPeriodEnd = now()->addDays(10);

        $subscription = $this->subscription($business, 'monthly');
        $subscription->update([
            'status' => 'active',
            'current_period_start' => now()->subDays(20),
            'current_period_end' => $currentPeriodEnd,
        ]);

        $stalePeriodEnd = $currentPeriodEnd->copy()->subMonth();

        $invoice = $this->invoice($business, $subscription, [
            'notes' => 'Subscription renewal invoice. RENEWAL_PERIOD_END:' . $stalePeriodEnd->toDateTimeString(),
        ]);
        $payment = $this->subscriptionPayment($invoice);

        $this->actingAs($admin)
            ->patch(route('platform.subscription-payments.verify', $payment))
            ->assertSessionHasErrors('payment');

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $payment->id,
            'status' => 'submitted',
        ]);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'unpaid',
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'active',
        ]);

        $this->patch(route('platform.subscription-payments.reject', $payment), [
            'rejection_reason' => 'Testing stale renewal protection.',
        ])->assertSessionHasErrors('payment');

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $payment->id,
            'status' => 'submitted',
        ]);
    }

}
