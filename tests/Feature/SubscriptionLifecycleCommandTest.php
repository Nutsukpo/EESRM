<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoiceItem;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionLifecycleCommandTest extends TestCase
{
    use RefreshDatabase;

    private function business(): Business
    {
        $owner = User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
        ]);

        return Business::create([
            'name' => 'Lifecycle Test Restaurant',
            'slug' => 'lifecycle-test-' . uniqid(),
            'email' => uniqid() . '@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
    }

    private function subscription(
        Business $business,
        string $status,
        array $overrides = []
    ): Subscription {
        return Subscription::create(array_merge([
            'business_id' => $business->id,
            'status' => $status,
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
        ], $overrides));
    }

    public function test_expired_active_subscription_enters_seven_day_grace_period(): void
    {
        $this->travelTo(now()->startOfDay());

        $business = $this->business();
        $periodEnd = now()->subDay();

        $subscription = $this->subscription($business, 'active', [
            'current_period_start' => now()->subMonth(),
            'current_period_end' => $periodEnd,
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertSuccessful();

        $fresh = $subscription->fresh();

        $this->assertSame('grace_period', $fresh->status);
        $this->assertTrue(
            $fresh->grace_ends_at->equalTo($periodEnd->copy()->addDays(7))
        );

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_grace_period_started',
            'user_id' => null,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'action' => 'subscription_grace_period_started',
        ]);
    }

    public function test_grace_period_subscription_expires_after_grace_deadline(): void
    {
        $this->travelTo(now()->startOfDay());

        $business = $this->business();

        $subscription = $this->subscription($business, 'grace_period', [
            'current_period_end' => now()->subDays(10),
            'grace_ends_at' => now()->subDays(3),
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertSuccessful();

        $this->assertSame('expired', $subscription->fresh()->status);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_expired',
            'user_id' => null,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'action' => 'subscription_expired',
        ]);
    }

    public function test_scheduled_cancellation_takes_effect_at_paid_period_end(): void
    {
        $this->travelTo(now()->startOfDay());

        $business = $this->business();
        $periodEnd = now()->subHours(4);

        $subscription = $this->subscription($business, 'active', [
            'current_period_end' => $periodEnd,
            'cancel_at_period_end' => true,
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertSuccessful();

        $fresh = $subscription->fresh();

        $this->assertSame('cancelled', $fresh->status);
        $this->assertTrue($fresh->cancelled_at->equalTo($periodEnd));
        $this->assertNull($fresh->grace_ends_at);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'subscription_cancelled',
        ]);
    }

    public function test_repeated_command_runs_do_not_duplicate_lifecycle_events(): void
    {
        $this->travelTo(now()->startOfDay());

        $business = $this->business();

        $subscription = $this->subscription($business, 'active', [
            'current_period_end' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:process-lifecycle')->assertSuccessful();
        $this->artisan('subscriptions:process-lifecycle')->assertSuccessful();

        $this->assertSame('grace_period', $subscription->fresh()->status);

        $this->assertSame(
            1,
            SubscriptionEvent::where('subscription_id', $subscription->id)
                ->where('action', 'subscription_grace_period_started')
                ->count()
        );

        $this->assertSame(
            1,
            AuditLog::where('business_id', $business->id)
                ->where('action', 'subscription_grace_period_started')
                ->count()
        );
    }

    public function test_grandfathered_pending_and_suspended_subscriptions_are_untouched(): void
    {
        $this->travelTo(now()->startOfDay());

        $business = $this->business();

        $grandfathered = $this->subscription($business, 'grandfathered', [
            'current_period_end' => now()->subYear(),
        ]);

        $pending = $this->subscription($business, 'pending_payment', [
            'current_period_end' => now()->subYear(),
        ]);

        $suspended = $this->subscription($business, 'suspended', [
            'current_period_end' => now()->subYear(),
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertSuccessful();

        $this->assertSame('grandfathered', $grandfathered->fresh()->status);
        $this->assertSame('pending_payment', $pending->fresh()->status);
        $this->assertSame('suspended', $suspended->fresh()->status);

        $this->assertDatabaseMissing('subscription_events', [
            'subscription_id' => $grandfathered->id,
        ]);

        $this->assertDatabaseMissing('subscription_events', [
            'subscription_id' => $pending->id,
        ]);

        $this->assertDatabaseMissing('subscription_events', [
            'subscription_id' => $suspended->id,
        ]);
    }

    public function test_lifecycle_command_generates_renewal_invoice_within_seven_days(): void
    {
        $business = $this->business();

        $periodStart = now()->subMonth();
        $periodEnd = now()->addDays(5);

        $subscription = $this->subscription($business, 'active', [
            'amount' => 100,
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'current_period_start' => $periodStart,
            'current_period_end' => $periodEnd,
            'cancel_at_period_end' => false,
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertExitCode(0);

        $invoice = SubscriptionInvoice::where('subscription_id', $subscription->id)
            ->first();

        $this->assertNotNull($invoice);
        $this->assertSame($business->id, $invoice->business_id);
        $this->assertSame('GHS', $invoice->currency);
        $this->assertEquals(100, $invoice->total);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(
            $periodEnd->toDateTimeString(),
            $invoice->due_at->toDateTimeString()
        );
        $this->assertStringContainsString(
            'RENEWAL_PERIOD_END:' . $periodEnd->toDateTimeString(),
            $invoice->notes
        );

        $this->assertDatabaseHas('subscription_invoice_items', [
            'invoice_id' => $invoice->id,
            'quantity' => 1,
            'unit_amount' => 100,
            'line_total' => 100,
        ]);

        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->id,
            'action' => 'renewal_invoice_created',
        ]);
    }

    public function test_lifecycle_command_does_not_create_duplicate_renewal_invoices(): void
    {
        $business = $this->business();

        $periodEnd = now()->addDays(5);

        $subscription = $this->subscription($business, 'active', [
            'amount' => 100,
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'current_period_start' => now()->subMonth(),
            'current_period_end' => $periodEnd,
            'cancel_at_period_end' => false,
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertExitCode(0);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertExitCode(0);

        $this->assertSame(
            1,
            SubscriptionInvoice::where('subscription_id', $subscription->id)->count()
        );

        $this->assertSame(
            1,
            SubscriptionEvent::where('subscription_id', $subscription->id)
                ->where('action', 'renewal_invoice_created')
                ->count()
        );
    }

    public function test_lifecycle_command_skips_renewal_invoice_for_scheduled_cancellation(): void
    {
        $business = $this->business();

        $subscription = $this->subscription($business, 'active', [
            'amount' => 100,
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'current_period_start' => now()->subMonth(),
            'current_period_end' => now()->addDays(5),
            'cancel_at_period_end' => true,
        ]);

        $this->artisan('subscriptions:process-lifecycle')
            ->assertExitCode(0);

        $this->assertSame(
            0,
            SubscriptionInvoice::where('subscription_id', $subscription->id)->count()
        );

        $this->assertSame(
            'active',
            $subscription->fresh()->status
        );
    }

}
