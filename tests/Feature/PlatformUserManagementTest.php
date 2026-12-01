<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'role' => 'platform_admin',
            'is_active' => true,
        ]);
    }

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'owner',
            'is_active' => true,
        ], $attributes));
    }

    private function makeBusiness(User $owner): Business
    {
        $business = Business::create([
            'name' => 'Test Restaurant',
            'slug' => 'test-restaurant-' . uniqid(),
            'status' => 'active',
            'created_by' => $owner->id,
        ]);

        $owner->businesses()->attach($business->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        return $business;
    }

    public function test_platform_admin_can_view_user_directory(): void
    {
        $admin = $this->platformAdmin();
        $this->makeUser();

        $this->actingAs($admin)
            ->get(route('platform.users.index'))
            ->assertOk()
            ->assertSee('Platform Users');
    }

    public function test_platform_admin_can_search_users(): void
    {
        $admin = $this->platformAdmin();
        $user = $this->makeUser(['name' => 'Searchable Restaurant Owner']);

        $this->actingAs($admin)
            ->get(route('platform.users.index', ['search' => 'Searchable']))
            ->assertOk()
            ->assertSee('Searchable Restaurant Owner');
    }

    public function test_platform_admin_can_view_user_profile_and_memberships(): void
    {
        $admin = $this->platformAdmin();
        $owner = $this->makeUser();
        $this->makeBusiness($owner);

        $this->actingAs($admin)
            ->get(route('platform.users.show', $owner))
            ->assertOk()
            ->assertSee($owner->email)
            ->assertSee('Test Restaurant');
    }

    public function test_platform_admin_can_deactivate_and_reactivate_user(): void
    {
        $admin = $this->platformAdmin();
        $user = $this->makeUser();

        $this->actingAs($admin)
            ->patch(route('platform.users.status', $user), [
                'is_active' => 0,
            ])
            ->assertRedirect(route('platform.users.show', $user));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => 0,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'auditable_type' => $user->getMorphClass(),
            'auditable_id' => $user->id,
            'action' => 'platform_user_deactivated',
        ]);

        $this->patch(route('platform.users.status', $user), [
            'is_active' => 1,
        ])->assertRedirect(route('platform.users.show', $user));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => 1,
        ]);
    }

    public function test_platform_admin_cannot_deactivate_own_account(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->patch(route('platform.users.status', $admin), [
                'is_active' => 0,
            ])
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'is_active' => 1,
        ]);
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = $this->makeUser([
            'email' => 'inactive@example.com',
            'password' => 'Password123!',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'email' => 'inactive@example.com',
            'password' => 'Password123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_with_existing_session_is_logged_out(): void
    {
        $user = $this->makeUser();
        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_restaurant_owner_cannot_access_platform_user_management(): void
    {
        $owner = $this->makeUser();

        $this->actingAs($owner)
            ->get(route('platform.users.index'))
            ->assertForbidden();
    }
}
