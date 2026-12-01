<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_sign_in_and_view_platform_dashboard(): void
    {
        $admin = User::factory()->create([
            'role' => 'platform_admin',
        ]);

        Business::create([
            'name' => 'Platform Test Restaurant',
            'slug' => 'platform-test-restaurant',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->post(route('platform.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('platform.dashboard'));

        $this->get(route('platform.dashboard'))
            ->assertOk()
            ->assertSee('Platform overview')
            ->assertSee('Platform Test Restaurant');
    }

    public function test_restaurant_owner_cannot_access_platform_dashboard(): void
    {
        $owner = User::factory()->create([
            'role' => 'owner',
        ]);

        $this->actingAs($owner)
            ->get(route('platform.dashboard'))
            ->assertForbidden();
    }

    public function test_cashier_cannot_access_platform_dashboard(): void
    {
        $cashier = User::factory()->create([
            'role' => 'cashier',
        ]);

        $this->actingAs($cashier)
            ->get(route('platform.dashboard'))
            ->assertForbidden();
    }

    public function test_restaurant_owner_cannot_sign_in_through_platform_login(): void
    {
        $owner = User::factory()->create([
            'role' => 'owner',
        ]);

        $this->post(route('platform.login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_platform_admin_cannot_enter_restaurant_routes(): void
    {
        $admin = User::factory()->create([
            'role' => 'platform_admin',
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_guest_cannot_view_platform_dashboard(): void
    {
        $this->get(route('platform.dashboard'))
            ->assertRedirect(route('login'));
    }
}
