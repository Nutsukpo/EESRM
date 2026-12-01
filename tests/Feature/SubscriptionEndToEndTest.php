<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SubscriptionEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_restaurant_registration_approval_and_subscription_journey(): void
    {
        /*
         * 1. Capture POS records before the subscription workflow.
         */
        $ordersBefore = Order::count();
        $paymentsBefore = Payment::count();

        /*
         * 2. A restaurant owner registers.
         */
        $this->post(route('register.store'), [
            'name' => 'E2E Restaurant Owner',
            'email' => 'e2e-owner@example.com',
            'password' => 'SecurePassword123',
            'password_confirmation' => 'SecurePassword123',
            'business_name' => 'E2E Test Restaurant',
            'business_email' => 'e2e-restaurant@example.com',
            'business_phone' => '0240000000',
            'business_address' => 'Accra, Ghana',
        ])->assertRedirect(route('login'));

        $owner = User::where('email', 'e2e-owner@example.com')->firstOrFail();

        $business = Business::where('name', 'E2E Test Restaurant')
            ->firstOrFail();

        $this->assertSame('owner', $owner->role);
        $this->assertSame('pending', $business->status);
        $this->assertDatabaseHas('business_user', [
            'user_id' => $owner->id,
            'business_id' => $business->id,
            'role' => 'owner',
            'is_default' => 1,
        ]);
        $this->assertGuest();

        /*
         * 3. Pending restaurant owner cannot sign in.
         */
        $this->post(route('login.store'), [
            'email' => 'e2e-owner@example.com',
            'password' => 'SecurePassword123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        /*
         * 4. EES Platform Admin approves the restaurant.
         */
        $admin = User::factory()->create([
            'name' => 'EES E2E Platform Admin',
            'email' => 'e2e-platform-admin@example.com',
            'role' => 'platform_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->patch(route('platform.applications.approve', $business))
            ->assertRedirect(route('platform.applications.show', $business));

        $business->refresh();

        $this->assertSame('active', $business->status);
        $this->assertSame($admin->id, $business->approved_by);
        $this->assertNotNull($business->approved_at);

        /*
         * 5. Platform Admin assigns an active GHS monthly plan.
         */
        $plan = SubscriptionPlan::create([
            'name' => 'E2E Starter',
            'slug' => 'e2e-starter',
            'description' => 'End-to-end test subscription plan.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $price = $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'amount' => 100,
            'is_active' => true,
        ]);

        $this->post(
            route('platform.subscriptions.store', $business),
            [
                'plan_price_id' => $price->id,
                'reason' => 'End-to-end subscription activation test.',
            ]
        )->assertRedirect(route('platform.subscriptions.assign', $business))
         ->assertSessionHas('success');

        $subscription = Subscription::where('business_id', $business->id)
            ->firstOrFail();

        $invoice = SubscriptionInvoice::where(
            'subscription_id',
            $subscription->id
        )->firstOrFail();

        $this->assertSame('pending_payment', $subscription->status);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('GHS', $subscription->currency);
        $this->assertSame('100.00', $subscription->amount);

        /*
         * 6. Owner signs in after approval.
         */
        Auth::logout();

        $this->post(route('login.store'), [
            'email' => 'e2e-owner@example.com',
            'password' => 'SecurePassword123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($owner);

        /*
         * 7. Owner can access billing but cannot access POS yet.
         */
        $this->get(route('billing.index'))->assertOk();

        $this->get(route('pos.index'))
            ->assertRedirect(route('billing.index'));

        $this->assertSame('pending_payment', $subscription->fresh()->status);

        /*
         * 8. Owner submits the full invoice payment.
         */
        $this->post(
            route('billing.payments.store', $invoice),
            [
                'payment_method' => 'mobile_money',
                'payment_reference' => 'E2E-MOMO-REFERENCE-001',
            ]
        )->assertRedirect(route('billing.invoices.show', $invoice))
         ->assertSessionHas('success');

        $subscriptionPayment = SubscriptionPayment::where(
            'invoice_id',
            $invoice->id
        )->firstOrFail();

        $this->assertSame('submitted', $subscriptionPayment->status);
        $this->assertSame('pending_payment', $subscription->fresh()->status);
        $this->assertSame('unpaid', $invoice->fresh()->status);

        /*
         * Payment submission must not unlock POS.
         */
        $this->get(route('pos.index'))
            ->assertRedirect(route('billing.index'));

        /*
         * 9. EES Platform Admin verifies the submitted payment.
         */
        Auth::logout();

        $this->actingAs($admin)
            ->patch(route(
                'platform.subscription-payments.verify',
                $subscriptionPayment
            ))
            ->assertRedirect();

        $subscriptionPayment->refresh();
        $invoice->refresh();
        $subscription->refresh();

        $this->assertSame('verified', $subscriptionPayment->status);
        $this->assertSame($admin->id, $subscriptionPayment->verified_by);
        $this->assertNotNull($subscriptionPayment->verified_at);

        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->paid_at);

        $this->assertSame('active', $subscription->status);
        $this->assertNotNull($subscription->starts_at);
        $this->assertNotNull($subscription->current_period_start);
        $this->assertNotNull($subscription->current_period_end);
        $this->assertNull($subscription->grace_ends_at);

        /*
         * 10. Owner signs in again and gains POS access.
         */
        Auth::logout();

        $this->post(route('login.store'), [
            'email' => 'e2e-owner@example.com',
            'password' => 'SecurePassword123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($owner);

        $this->get(route('pos.index'))->assertOk();

        /*
         * 11. Subscription billing must not alter restaurant POS records.
         */
        $this->assertSame($ordersBefore, Order::count());
        $this->assertSame($paymentsBefore, Payment::count());
    }
}
