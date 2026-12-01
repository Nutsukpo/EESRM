<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(string $email = 'owner@example.com'): User
    {
        return User::factory()->create([
            'name' => 'Restaurant Owner',
            'email' => $email,
            'role' => 'owner',
            'is_active' => true,
        ]);
    }

    private function makePlatformAdmin(): User
    {
        return User::factory()->create([
            'name' => 'EES Platform Admin',
            'email' => 'platform@example.com',
            'role' => 'platform_admin',
            'is_active' => true,
        ]);
    }

    private function makeBusiness(
        User $owner,
        string $status = 'pending',
        string $name = 'Test Restaurant',
        ?string $rejectionReason = null
    ): Business {
        $business = Business::create([
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::lower(Str::random(6)),
            'email' => 'restaurant@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => $status,
            'created_by' => $owner->id,
            'rejection_reason' => $rejectionReason,
        ]);

        $owner->businesses()->attach($business->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        return $business;
    }

    public function test_owner_with_pending_application_cannot_sign_in(): void
    {
        $owner = $this->makeOwner();
        $this->makeBusiness($owner, 'pending');

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])
            ->assertSessionHasErrors('email')
            ->assertSessionHasErrors([
                'email' => 'Your restaurant application is still pending EES review. You can sign in after it is approved.',
            ]);

        $this->assertGuest();
    }

    public function test_owner_with_rejected_application_sees_rejection_reason(): void
    {
        $owner = $this->makeOwner();
        $this->makeBusiness(
            $owner,
            'rejected',
            'Rejected Restaurant',
            'Please provide the required business registration documents.'
        );

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])
            ->assertSessionHasErrors('email');

        $errors = session('errors');
        $this->assertStringContainsString(
            'Please provide the required business registration documents.',
            $errors->first('email')
        );

        $this->assertGuest();
    }

    public function test_owner_with_suspended_restaurant_cannot_sign_in(): void
    {
        $owner = $this->makeOwner();
        $this->makeBusiness($owner, 'suspended');

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_owner_can_sign_in_if_at_least_one_restaurant_is_active(): void
    {
        $owner = $this->makeOwner();
        $this->makeBusiness($owner, 'pending', 'Pending Restaurant');
        $this->makeBusiness($owner, 'active', 'Approved Restaurant');

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($owner);
    }

    public function test_platform_admin_can_view_pending_applications(): void
    {
        $admin = $this->makePlatformAdmin();
        $owner = $this->makeOwner();
        $business = $this->makeBusiness($owner);

        $this->actingAs($admin)
            ->get(route('platform.applications.index'))
            ->assertOk()
            ->assertSee($business->name);
    }

    public function test_platform_admin_can_approve_pending_application(): void
    {
        $admin = $this->makePlatformAdmin();
        $owner = $this->makeOwner();
        $business = $this->makeBusiness($owner);

        $this->actingAs($admin)
            ->patch(route('platform.applications.approve', $business))
            ->assertRedirect(route('platform.applications.show', $business))
            ->assertSessionHas('success');

        $business->refresh();

        $this->assertSame('active', $business->status);
        $this->assertSame($admin->id, $business->approved_by);
        $this->assertNotNull($business->approved_at);
        $this->assertNull($business->rejected_by);
        $this->assertNull($business->rejection_reason);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform_restaurant_application_approved',
            'user_id' => $admin->id,
            'auditable_id' => $business->id,
        ]);

        $this->post(route('platform.logout'));

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($owner);
    }

    public function test_platform_admin_can_reject_pending_application_with_reason(): void
    {
        $admin = $this->makePlatformAdmin();
        $owner = $this->makeOwner();
        $business = $this->makeBusiness($owner);

        $reason = 'Business registration documents are incomplete.';

        $this->actingAs($admin)
            ->patch(route('platform.applications.reject', $business), [
                'rejection_reason' => $reason,
            ])
            ->assertRedirect(route('platform.applications.show', $business))
            ->assertSessionHas('success');

        $business->refresh();

        $this->assertSame('rejected', $business->status);
        $this->assertSame($admin->id, $business->rejected_by);
        $this->assertNotNull($business->rejected_at);
        $this->assertSame($reason, $business->rejection_reason);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform_restaurant_application_rejected',
            'user_id' => $admin->id,
            'auditable_id' => $business->id,
        ]);

        $this->post(route('platform.logout'));

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_rejection_requires_a_reason(): void
    {
        $admin = $this->makePlatformAdmin();
        $owner = $this->makeOwner();
        $business = $this->makeBusiness($owner);

        $this->actingAs($admin)
            ->patch(route('platform.applications.reject', $business), [
                'rejection_reason' => '',
            ])
            ->assertSessionHasErrors('rejection_reason');

        $this->assertSame('pending', $business->fresh()->status);
    }

    public function test_non_pending_application_cannot_be_approved_or_rejected(): void
    {
        $admin = $this->makePlatformAdmin();
        $owner = $this->makeOwner();
        $business = $this->makeBusiness($owner, 'active');

        $this->actingAs($admin)
            ->patch(route('platform.applications.approve', $business))
            ->assertSessionHasErrors('application');

        $this->patch(route('platform.applications.reject', $business), [
            'rejection_reason' => 'Not applicable',
        ])->assertSessionHasErrors('application');

        $this->assertSame('active', $business->fresh()->status);
    }

    public function test_wrong_password_does_not_reveal_application_status(): void
    {
        $owner = $this->makeOwner();
        $this->makeBusiness($owner, 'pending');

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors([
            'email' => 'The email or password is incorrect.',
        ]);
    }
}
