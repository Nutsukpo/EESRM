<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionPlanManagementTest extends TestCase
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

    private function feature(string $slug = 'pos'): SubscriptionFeature
    {
        return SubscriptionFeature::create([
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'description' => 'Feature used by subscription plan tests.',
            'value_type' => 'boolean',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Test Starter',
            'slug' => 'test-starter',
            'description' => 'A test subscription plan.',
            'is_active' => 1,
            'sort_order' => 10,
            'prices' => [
                'monthly' => 100,
                'annual' => 1000,
            ],
            'features' => [],
        ], $overrides);
    }

    private function businessFor(User $owner): Business
    {
        return Business::create([
            'name' => 'Snapshot Restaurant',
            'slug' => 'snapshot-restaurant-' . uniqid(),
            'email' => uniqid() . '@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
    }

    public function test_platform_admin_can_view_plans_and_create_form(): void
    {
        $admin = $this->platformAdmin();

        SubscriptionPlan::create([
            'name' => 'Visible Starter',
            'slug' => 'visible-starter',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('platform.subscription-plans.index'))
            ->assertOk()
            ->assertSee('Visible Starter');

        $this->actingAs($admin)
            ->get(route('platform.subscription-plans.create'))
            ->assertOk()
            ->assertSee('Create subscription plan');
    }

    public function test_platform_admin_can_create_plan_with_prices_features_and_audit_log(): void
    {
        $admin = $this->platformAdmin();
        $feature = $this->feature('pos');

        $this->actingAs($admin)
            ->post(route('platform.subscription-plans.store'), $this->payload([
                'features' => ['pos'],
            ]))
            ->assertRedirect(route('platform.subscription-plans.index'))
            ->assertSessionHas('success');

        $plan = SubscriptionPlan::where('slug', 'test-starter')->firstOrFail();

        $this->assertDatabaseHas('subscription_plan_prices', [
            'plan_id' => $plan->id,
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'amount' => 100,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('subscription_plan_prices', [
            'plan_id' => $plan->id,
            'currency' => 'GHS',
            'billing_interval' => 'annual',
            'amount' => 1000,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('subscription_plan_feature', [
            'plan_id' => $plan->id,
            'feature_id' => $feature->id,
            'value' => 'enabled',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => null,
            'user_id' => $admin->id,
            'action' => 'subscription_plan_created',
        ]);
    }

    public function test_platform_admin_can_edit_plan_prices_and_features(): void
    {
        $admin = $this->platformAdmin();
        $oldFeature = $this->feature('pos');
        $newFeature = $this->feature('advanced-reports');

        $plan = SubscriptionPlan::create([
            'name' => 'Editable Plan',
            'slug' => 'editable-plan',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'amount' => 100,
            'is_active' => true,
        ]);

        $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'annual',
            'amount' => 1000,
            'is_active' => true,
        ]);

        $plan->features()->attach($oldFeature->id, ['value' => 'enabled']);

        $this->actingAs($admin)
            ->get(route('platform.subscription-plans.edit', $plan))
            ->assertOk()
            ->assertSee('Edit subscription plan');

        $this->actingAs($admin)
            ->put(route('platform.subscription-plans.update', $plan), $this->payload([
                'name' => 'Updated Professional',
                'slug' => 'updated-professional',
                'description' => 'After edit.',
                'prices' => [
                    'monthly' => 200,
                    'annual' => 2000,
                ],
                'features' => ['advanced-reports'],
            ]))
            ->assertRedirect(route('platform.subscription-plans.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $plan->id,
            'name' => 'Updated Professional',
            'slug' => 'updated-professional',
        ]);

        $this->assertDatabaseHas('subscription_plan_prices', [
            'plan_id' => $plan->id,
            'billing_interval' => 'monthly',
            'amount' => 200,
        ]);

        $this->assertDatabaseHas('subscription_plan_prices', [
            'plan_id' => $plan->id,
            'billing_interval' => 'annual',
            'amount' => 2000,
        ]);

        $this->assertDatabaseHas('subscription_plan_feature', [
            'plan_id' => $plan->id,
            'feature_id' => $newFeature->id,
        ]);

        $this->assertDatabaseMissing('subscription_plan_feature', [
            'plan_id' => $plan->id,
            'feature_id' => $oldFeature->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => null,
            'user_id' => $admin->id,
            'action' => 'subscription_plan_updated',
        ]);
    }

    public function test_invalid_annual_price_is_rejected_when_creating_plan(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->post(route('platform.subscription-plans.store'), $this->payload([
                'prices' => [
                    'monthly' => 100,
                    'annual' => 1200,
                ],
            ]))
            ->assertSessionHasErrors('prices.annual');

        $this->assertDatabaseMissing('subscription_plans', [
            'slug' => 'test-starter',
        ]);
    }

    public function test_invalid_annual_price_is_rejected_when_updating_plan(): void
    {
        $admin = $this->platformAdmin();

        $plan = SubscriptionPlan::create([
            'name' => 'Existing Plan',
            'slug' => 'existing-plan',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'amount' => 100,
            'is_active' => true,
        ]);

        $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'annual',
            'amount' => 1000,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->put(route('platform.subscription-plans.update', $plan), $this->payload([
                'name' => 'Existing Plan',
                'slug' => 'existing-plan',
                'prices' => [
                    'monthly' => 100,
                    'annual' => 1100,
                ],
            ]))
            ->assertSessionHasErrors('prices.annual');

        $this->assertDatabaseHas('subscription_plan_prices', [
            'plan_id' => $plan->id,
            'billing_interval' => 'annual',
            'amount' => 1000,
        ]);
    }

    public function test_restaurant_owner_cannot_access_plan_administration(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->get(route('platform.subscription-plans.index'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('platform.subscription-plans.create'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('platform.subscription-plans.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_guest_cannot_access_plan_administration(): void
    {
        $this->get(route('platform.subscription-plans.index'))
            ->assertRedirect(route('login'));

        $this->get(route('platform.subscription-plans.create'))
            ->assertRedirect(route('login'));
    }

    public function test_plan_price_changes_do_not_change_existing_subscription_snapshot(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->owner();
        $business = $this->businessFor($owner);

        $plan = SubscriptionPlan::create([
            'name' => 'Snapshot Plan',
            'slug' => 'snapshot-plan',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $monthlyPrice = $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'monthly',
            'amount' => 100,
            'is_active' => true,
        ]);

        $plan->prices()->create([
            'currency' => 'GHS',
            'billing_interval' => 'annual',
            'amount' => 1000,
            'is_active' => true,
        ]);

        $subscription = Subscription::create([
            'business_id' => $business->id,
            'plan_id' => $plan->id,
            'plan_price_id' => $monthlyPrice->id,
            'status' => 'active',
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
            'created_by' => $owner->id,
        ]);

        $this->actingAs($admin)
            ->put(route('platform.subscription-plans.update', $plan), $this->payload([
                'name' => 'Snapshot Plan',
                'slug' => 'snapshot-plan',
                'prices' => [
                    'monthly' => 150,
                    'annual' => 1500,
                ],
            ]))
            ->assertRedirect(route('platform.subscription-plans.index'));

        $this->assertDatabaseHas('subscription_plan_prices', [
            'id' => $monthlyPrice->id,
            'amount' => 150,
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'plan_id' => $plan->id,
            'plan_price_id' => $monthlyPrice->id,
            'currency' => 'GHS',
            'amount' => 100,
            'billing_interval' => 'monthly',
        ]);
    }
}
