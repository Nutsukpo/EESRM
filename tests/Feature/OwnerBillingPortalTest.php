<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerBillingPortalTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
        ]);
    }

    private function restaurant(User $owner, string $name = 'Test Restaurant'): Business
    {
        $business = Business::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'email' => strtolower(str_replace(' ', '', $name)) . '@example.com',
            'status' => 'active',
            'created_by' => $owner->id,
        ]);

        $business->users()->attach($owner->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        return $business;
    }

    private function cashier(Business $business): User
    {
        $cashier = User::factory()->create([
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $business->users()->attach($cashier->id, [
            'role' => 'cashier',
            'is_default' => true,
        ]);

        return $cashier;
    }

    private function invoice(Business $business, array $overrides = []): SubscriptionInvoice
    {
        $subscription = Subscription::create([
            'business_id' => $business->id,
            'status' => 'pending_payment',
            'currency' => 'GHS',
            'amount' => 200,
            'billing_interval' => 'monthly',
        ]);

        return SubscriptionInvoice::create(array_merge([
            'business_id' => $business->id,
            'subscription_id' => $subscription->id,
            'invoice_number' => 'TEST-' . strtoupper(uniqid()),
            'currency' => 'GHS',
            'subtotal' => 200,
            'discount' => 0,
            'total' => 200,
            'issued_at' => now(),
            'status' => 'unpaid',
        ], $overrides));
    }

    private function selectBusiness(User $user, Business $business): void
    {
        $this->actingAs($user)
            ->withSession(['active_business_id' => $business->id]);
    }

    private function paymentPayload(): array
    {
        return [
            'payment_method' => 'mobile_money',
            'payment_reference' => 'MOMO-TEST-12345',
        ];
    }

    public function test_restaurant_owner_can_view_billing_dashboard(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $this->invoice($business);

        $this->selectBusiness($owner, $business);

        $this->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Subscription Billing')
            ->assertSee($business->name);
    }

    public function test_restaurant_owner_can_view_invoice_directory_and_details(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $invoice = $this->invoice($business);

        $this->selectBusiness($owner, $business);

        $this->get(route('billing.invoices'))
            ->assertOk()
            ->assertSee($invoice->invoice_number);

        $this->get(route('billing.invoices.show', $invoice->id))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('Submit payment for verification');
    }

    public function test_cashier_cannot_access_billing_portal(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $cashier = $this->cashier($business);

        $this->selectBusiness($cashier, $business);

        $this->get(route('billing.index'))
            ->assertForbidden();

        $this->get(route('billing.invoices'))
            ->assertForbidden();
    }

    public function test_owner_cannot_view_another_restaurants_invoice(): void
    {
        $ownerOne = $this->owner();
        $businessOne = $this->restaurant($ownerOne, 'Restaurant One');

        $ownerTwo = $this->owner();
        $businessTwo = $this->restaurant($ownerTwo, 'Restaurant Two');

        $foreignInvoice = $this->invoice($businessTwo);

        $this->selectBusiness($ownerOne, $businessOne);

        $this->get(route('billing.invoices.show', $foreignInvoice->id))
            ->assertNotFound();

        $this->post(
            route('billing.payments.store', $foreignInvoice->id),
            $this->paymentPayload()
        )->assertNotFound();
    }

    public function test_payment_submission_uses_full_invoice_amount_and_does_not_activate_subscription(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $invoice = $this->invoice($business);

        $this->selectBusiness($owner, $business);

        $this->post(
            route('billing.payments.store', $invoice->id),
            array_merge($this->paymentPayload(), [
                // This forged amount must be ignored by the server.
                'amount' => '1.00',
            ])
        )->assertRedirect(route('billing.invoices.show', $invoice->id));

        $payment = SubscriptionPayment::where('invoice_id', $invoice->id)->firstOrFail();

        $this->assertSame('200.00', $payment->amount);
        $this->assertSame('GHS', $payment->currency);
        $this->assertSame('submitted', $payment->status);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'unpaid',
            'paid_at' => null,
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $invoice->subscription_id,
            'status' => 'pending_payment',
            'current_period_start' => null,
            'current_period_end' => null,
        ]);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $invoice->subscription_id,
            'action' => 'payment_submitted',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'action' => 'subscription_payment_submitted',
            'auditable_type' => SubscriptionPayment::class,
            'auditable_id' => $payment->id,
        ]);
    }

    public function test_duplicate_payment_submission_is_blocked(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $invoice = $this->invoice($business);

        $this->selectBusiness($owner, $business);

        $this->post(
            route('billing.payments.store', $invoice->id),
            $this->paymentPayload()
        )->assertRedirect();

        $this->post(
            route('billing.payments.store', $invoice->id),
            $this->paymentPayload()
        )->assertStatus(422);

        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_owner_can_resubmit_payment_after_previous_submission_was_rejected(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $invoice = $this->invoice($business);

        SubscriptionPayment::create([
            'invoice_id' => $invoice->id,
            'business_id' => $business->id,
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'payment_method' => 'bank_transfer',
            'status' => 'rejected',
            'submitted_at' => now()->subDay(),
            'rejection_reason' => 'Reference could not be confirmed.',
        ]);

        $this->selectBusiness($owner, $business);

        $this->post(
            route('billing.payments.store', $invoice->id),
            $this->paymentPayload()
        )->assertRedirect();

        $this->assertDatabaseCount('subscription_payments', 2);

        $this->assertDatabaseHas('subscription_payments', [
            'invoice_id' => $invoice->id,
            'status' => 'submitted',
            'payment_reference' => 'MOMO-TEST-12345',
        ]);
    }

    public function test_owner_can_submit_payment_evidence_to_private_storage(): void
    {
        Storage::fake('local');

        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $invoice = $this->invoice($business);

        $this->selectBusiness($owner, $business);

        $this->post(
            route('billing.payments.store', $invoice->id),
            array_merge($this->paymentPayload(), [
                'evidence' => UploadedFile::fake()->create(
                    'payment-receipt.pdf',
                    100,
                    'application/pdf'
                ),
            ])
        )->assertRedirect();

        $payment = SubscriptionPayment::where('invoice_id', $invoice->id)->firstOrFail();

        $this->assertNotEmpty($payment->evidence_path);
        Storage::disk('local')->assertExists($payment->evidence_path);
    }

    public function test_payment_evidence_is_only_available_to_its_restaurant_owner(): void
    {
        Storage::fake('local');

        $ownerOne = $this->owner();
        $businessOne = $this->restaurant($ownerOne, 'Evidence Restaurant One');

        $ownerTwo = $this->owner();
        $businessTwo = $this->restaurant($ownerTwo, 'Evidence Restaurant Two');

        $invoice = $this->invoice($businessOne);

        $path = 'subscription-payment-evidence/' . $businessOne->id . '/receipt.pdf';
        Storage::disk('local')->put($path, 'test evidence');

        $payment = SubscriptionPayment::create([
            'invoice_id' => $invoice->id,
            'business_id' => $businessOne->id,
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'payment_method' => 'bank_transfer',
            'evidence_path' => $path,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->selectBusiness($ownerTwo, $businessTwo);

        $this->get(route('billing.payments.evidence', $payment->id))
            ->assertNotFound();

        $this->selectBusiness($ownerOne, $businessOne);

        $this->get(route('billing.payments.evidence', $payment->id))
            ->assertOk();
    }

    public function test_guest_cannot_access_billing_portal(): void
    {
        $this->get(route('billing.index'))
            ->assertRedirect(route('login'));
    }

    public function test_paid_invoice_cannot_receive_another_payment_submission(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $invoice = $this->invoice($business, [
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->selectBusiness($owner, $business);

        $this->post(
            route('billing.payments.store', $invoice->id),
            $this->paymentPayload()
        )->assertStatus(422);

        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_owner_can_schedule_subscription_cancellation_at_period_end(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);

        $periodStart = now()->subDays(20);
        $periodEnd = now()->addDays(10);

        $subscription = Subscription::create([
            'business_id' => $business->id,
            'plan_id' => null,
            'plan_price_id' => null,
            'status' => 'active',
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
            'starts_at' => $periodStart,
            'current_period_start' => $periodStart,
            'current_period_end' => $periodEnd,
            'cancel_at_period_end' => false,
        ]);

        $this->selectBusiness($owner, $business);

        $this->post(route('billing.subscription.cancel'))
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('success');

        $fresh = $subscription->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertTrue($fresh->cancel_at_period_end);
        $this->assertSame(
            $periodEnd->toDateTimeString(),
            $fresh->current_period_end->toDateTimeString()
        );

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_cancellation_scheduled',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'action' => 'subscription_cancellation_scheduled',
        ]);
    }

    public function test_cashier_cannot_schedule_subscription_cancellation(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $cashier = $this->cashier($business);

        $subscription = Subscription::create([
            'business_id' => $business->id,
            'plan_id' => null,
            'plan_price_id' => null,
            'status' => 'active',
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
            'starts_at' => now()->subDays(10),
            'current_period_start' => now()->subDays(10),
            'current_period_end' => now()->addDays(20),
            'cancel_at_period_end' => false,
        ]);

        $this->selectBusiness($cashier, $business);

        $this->post(route('billing.subscription.cancel'))
            ->assertForbidden();

        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
        $this->assertSame('active', $subscription->fresh()->status);
    }

    public function test_owner_cannot_schedule_cancellation_during_grace_period(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);

        $subscription = Subscription::create([
            'business_id' => $business->id,
            'plan_id' => null,
            'plan_price_id' => null,
            'status' => 'grace_period',
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
            'starts_at' => now()->subMonth(),
            'current_period_start' => now()->subMonth(),
            'current_period_end' => now()->subDays(2),
            'grace_ends_at' => now()->addDays(5),
            'cancel_at_period_end' => false,
        ]);

        $this->selectBusiness($owner, $business);

        $this->post(route('billing.subscription.cancel'))
            ->assertUnprocessable();

        $fresh = $subscription->fresh();

        $this->assertSame('grace_period', $fresh->status);
        $this->assertFalse($fresh->cancel_at_period_end);

        $this->assertDatabaseMissing('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_cancellation_scheduled',
        ]);
    }

}
