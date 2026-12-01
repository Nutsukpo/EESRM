<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformSubscriptionManagementTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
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

    private function restaurant(User $owner, string $status = 'active'): Business
    {
        return Business::create([
            'name' => 'Subscription Test Restaurant',
            'slug' => 'subscription-test-' . uniqid(),
            'email' => uniqid() . '@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => $status,
            'created_by' => $owner->id,
        ]);
    }

    private function price(
        string $interval = 'monthly',
        float $amount = 100,
        string $planName = 'Starter'
    ): SubscriptionPlanPrice {
        $plan = SubscriptionPlan::create([
            'name' => $planName,
            'slug' => strtolower($planName) . '-' . uniqid(),
            'description' => 'Subscription test plan.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => $interval,
            'amount' => $amount,
            'is_active' => true,
        ]);
    }

    private function assignPayload(
        SubscriptionPlanPrice $price,
        array $overrides = []
    ): array {
        return array_replace([
            'plan_price_id' => $price->id,
            'reason' => 'Initial subscription assignment for testing.',
        ], $overrides);
    }

    public function test_platform_admin_can_view_restaurant_subscription_page(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $this->price();

        $this->actingAs($admin)
            ->get(route('platform.subscriptions.assign', $business))
            ->assertOk()
            ->assertSee($business->name)
            ->assertSee('Assign a plan')
            ->assertSee('Starter');
    }

    public function test_platform_admin_can_assign_monthly_plan_and_generate_invoice(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price('monthly', 100);

        $this->actingAs($admin)
            ->post(
                route('platform.subscriptions.store', $business),
                $this->assignPayload($price)
            )
            ->assertRedirect(route('platform.subscriptions.assign', $business))
            ->assertSessionHas('success');

        $subscription = Subscription::where('business_id', $business->id)
            ->firstOrFail();

        $this->assertSame('pending_payment', $subscription->status);
        $this->assertSame('GHS', $subscription->currency);
        $this->assertSame('100.00', $subscription->amount);
        $this->assertSame('monthly', $subscription->billing_interval);
        $this->assertSame($price->plan_id, $subscription->plan_id);
        $this->assertSame($price->id, $subscription->plan_price_id);

        $invoice = SubscriptionInvoice::where('subscription_id', $subscription->id)
            ->firstOrFail();

        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('GHS', $invoice->currency);
        $this->assertSame('100.00', $invoice->total);
        $this->assertNotEmpty($invoice->invoice_number);

        $this->assertDatabaseHas('subscription_invoice_items', [
            'invoice_id' => $invoice->id,
            'quantity' => 1,
            'unit_amount' => 100,
            'line_total' => 100,
        ]);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'business_id' => $business->id,
            'user_id' => $admin->id,
            'action' => 'subscription_assigned',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'user_id' => $admin->id,
            'action' => 'platform_subscription_assigned',
            'auditable_type' => $subscription->getMorphClass(),
            'auditable_id' => $subscription->id,
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'pending_payment',
            'starts_at' => null,
            'current_period_start' => null,
            'current_period_end' => null,
        ]);
    }

    public function test_annual_plan_price_and_billing_interval_are_snapshotted(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price('annual', 1000, 'Starter');

        $this->actingAs($admin)
            ->post(
                route('platform.subscriptions.store', $business),
                $this->assignPayload($price)
            )
            ->assertRedirect();

        $subscription = Subscription::where('business_id', $business->id)
            ->firstOrFail();

        $this->assertSame('annual', $subscription->billing_interval);
        $this->assertSame('1000.00', $subscription->amount);

        $invoice = SubscriptionInvoice::where('subscription_id', $subscription->id)
            ->firstOrFail();

        $this->assertSame('1000.00', $invoice->total);
        $this->assertSame('1000.00', $invoice->subtotal);
    }

    public function test_assignment_reason_is_recorded_in_event_and_audit_log(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price();

        $reason = 'Restaurant requested its first paid subscription.';

        $this->actingAs($admin)
            ->post(
                route('platform.subscriptions.store', $business),
                $this->assignPayload($price, ['reason' => $reason])
            )
            ->assertRedirect();

        $subscription = Subscription::where('business_id', $business->id)
            ->firstOrFail();

        $event = SubscriptionEvent::where('subscription_id', $subscription->id)
            ->firstOrFail();

        $this->assertSame($reason, $event->new_values['reason']);

        $audit = AuditLog::where('action', 'platform_subscription_assigned')
            ->where('auditable_id', $subscription->id)
            ->firstOrFail();

        $this->assertSame($reason, $audit->new_values['reason']);
    }

    public function test_grandfathered_restaurant_cannot_be_assigned_a_paid_plan(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price();

        Subscription::create([
            'business_id' => $business->id,
            'status' => 'grandfathered',
            'grandfathered_at' => now(),
            'grandfathered_reason' => 'Existing restaurant at rollout.',
        ]);

        $this->actingAs($admin)
            ->post(
                route('platform.subscriptions.store', $business),
                $this->assignPayload($price)
            )
            ->assertSessionHasErrors('plan_price_id');

        $this->assertSame(
            1,
            Subscription::where('business_id', $business->id)->count()
        );

        $this->assertSame(
            0,
            SubscriptionInvoice::where('business_id', $business->id)->count()
        );
    }

    public function test_restaurant_with_pending_subscription_cannot_receive_duplicate_assignment(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price();

        Subscription::create([
            'business_id' => $business->id,
            'status' => 'pending_payment',
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
        ]);

        $this->actingAs($admin)
            ->post(
                route('platform.subscriptions.store', $business),
                $this->assignPayload($price)
            )
            ->assertSessionHasErrors('plan_price_id');

        $this->assertSame(
            1,
            Subscription::where('business_id', $business->id)->count()
        );
    }

    public function test_pending_or_suspended_restaurant_cannot_be_assigned_a_plan(): void
    {
        $admin = $this->platformAdmin();
        $price = $this->price();

        foreach (['pending', 'suspended'] as $status) {
            $owner = $this->owner();
            $business = $this->restaurant($owner, $status);

            $this->actingAs($admin)
                ->post(
                    route('platform.subscriptions.store', $business),
                    $this->assignPayload($price)
                )
                ->assertSessionHasErrors('plan_price_id');

            $this->assertDatabaseMissing('subscriptions', [
                'business_id' => $business->id,
            ]);
        }
    }

    public function test_restaurant_owner_cannot_access_platform_subscription_management(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price();

        $this->actingAs($owner)
            ->get(route('platform.subscriptions.assign', $business))
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(
                route('platform.subscriptions.store', $business),
                $this->assignPayload($price)
            )
            ->assertForbidden();
    }

    public function test_guest_cannot_access_platform_subscription_management(): void
    {
        $owner = $this->owner();
        $business = $this->restaurant($owner);
        $price = $this->price();

        $this->get(route('platform.subscriptions.assign', $business))
            ->assertRedirect(route('login'));

        $this->post(
            route('platform.subscriptions.store', $business),
            $this->assignPayload($price)
        )->assertRedirect(route('login'));
    }
}
