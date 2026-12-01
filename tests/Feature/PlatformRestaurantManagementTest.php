<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformRestaurantManagementTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create(['role' => 'platform_admin']);
    }

    private function restaurant(User $owner, string $name, string $status = 'active'): Business
    {
        $business = Business::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'email' => strtolower(str_replace(' ', '', $name)) . '@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => $status,
            'created_by' => $owner->id,
        ]);

        $owner->businesses()->attach($business->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        return $business;
    }

    public function test_platform_admin_can_view_restaurant_directory(): void
    {
        $admin = $this->platformAdmin();
        $owner = User::factory()->create(['role' => 'owner']);
        $this->restaurant($owner, 'Sunrise Restaurant');

        $this->actingAs($admin)
            ->get(route('platform.restaurants.index'))
            ->assertOk()
            ->assertSee('Sunrise Restaurant')
            ->assertSee($owner->name);
    }

    public function test_platform_admin_can_search_restaurants_by_name_and_owner(): void
    {
        $admin = $this->platformAdmin();
        $owner = User::factory()->create(['name' => 'Kwame Mensah', 'role' => 'owner']);
        $this->restaurant($owner, 'Sunrise Restaurant');

        $otherOwner = User::factory()->create(['name' => 'Ama Boateng', 'role' => 'owner']);
        $this->restaurant($otherOwner, 'Ocean View Cafe');

        $this->actingAs($admin)
            ->get(route('platform.restaurants.index', ['search' => 'Sunrise']))
            ->assertOk()
            ->assertSee('Sunrise Restaurant')
            ->assertDontSee('Ocean View Cafe');

        $this->actingAs($admin)
            ->get(route('platform.restaurants.index', ['search' => 'Ama Boateng']))
            ->assertOk()
            ->assertSee('Ocean View Cafe')
            ->assertDontSee('Sunrise Restaurant');
    }

    public function test_platform_admin_can_filter_restaurants_by_status(): void
    {
        $admin = $this->platformAdmin();
        $ownerA = User::factory()->create(['role' => 'owner']);
        $ownerB = User::factory()->create(['role' => 'owner']);
        $this->restaurant($ownerA, 'Active Place', 'active');
        $this->restaurant($ownerB, 'Suspended Place', 'suspended');

        $this->actingAs($admin)
            ->get(route('platform.restaurants.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertSee('Suspended Place')
            ->assertDontSee('Active Place');
    }

    public function test_platform_admin_can_view_restaurant_details(): void
    {
        $admin = $this->platformAdmin();
        $owner = User::factory()->create(['role' => 'owner']);
        $business = $this->restaurant($owner, 'Detailed Restaurant');

        $this->actingAs($admin)
            ->get(route('platform.restaurants.show', $business))
            ->assertOk()
            ->assertSee('Detailed Restaurant')
            ->assertSee('Restaurant owner')
            ->assertSee('Staff members');
    }

    public function test_platform_admin_can_suspend_and_activate_restaurant_with_audit_entries(): void
    {
        $admin = $this->platformAdmin();
        $owner = User::factory()->create(['role' => 'owner']);
        $business = $this->restaurant($owner, 'Status Restaurant');

        $this->actingAs($admin)
            ->patch(route('platform.restaurants.status', $business), ['status' => 'suspended'])
            ->assertRedirect(route('platform.restaurants.show', $business));

        $this->assertDatabaseHas('businesses', [
            'id' => $business->id,
            'status' => 'suspended',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => null,
            'user_id' => $admin->id,
            'action' => 'platform_restaurant_suspended',
            'auditable_type' => $business->getMorphClass(),
            'auditable_id' => $business->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('platform.restaurants.status', $business), ['status' => 'active'])
            ->assertRedirect(route('platform.restaurants.show', $business));

        $this->assertDatabaseHas('businesses', [
            'id' => $business->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => null,
            'user_id' => $admin->id,
            'action' => 'platform_restaurant_activated',
            'auditable_id' => $business->id,
        ]);

        $this->assertSame(2, \App\Models\AuditLog::where('auditable_id', $business->id)->count());
    }

    public function test_platform_admin_cannot_submit_unsupported_restaurant_status(): void
    {
        $admin = $this->platformAdmin();
        $owner = User::factory()->create(['role' => 'owner']);
        $business = $this->restaurant($owner, 'Protected Restaurant');

        $this->actingAs($admin)
            ->patch(route('platform.restaurants.status', $business), ['status' => 'deleted'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('businesses', [
            'id' => $business->id,
            'status' => 'active',
        ]);
    }

    public function test_restaurant_owner_cannot_access_platform_restaurant_management(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $business = $this->restaurant($owner, 'Private Restaurant');

        $this->actingAs($owner)
            ->get(route('platform.restaurants.index'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('platform.restaurants.show', $business))
            ->assertForbidden();

        $this->actingAs($owner)
            ->patch(route('platform.restaurants.status', $business), ['status' => 'suspended'])
            ->assertForbidden();
    }

    public function test_guest_is_redirected_from_platform_restaurant_management(): void
    {
        $this->get(route('platform.restaurants.index'))
            ->assertRedirect(route('login'));
    }
}
