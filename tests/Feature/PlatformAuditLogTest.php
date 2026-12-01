<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAuditLogTest extends TestCase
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

    private function business(User $owner, string $name): Business
    {
        $business = Business::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid(),
            'status' => 'active',
            'created_by' => $owner->id,
        ]);

        $owner->businesses()->attach($business->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        return $business;
    }

    private function makeLog(User $user, ?Business $business, string $action): AuditLog
    {
        return AuditLog::create([
            'business_id' => $business?->id,
            'user_id' => $user->id,
            'action' => $action,
            'description' => 'Audit test: ' . $action,
            'old_values' => ['status' => 'old'],
            'new_values' => ['status' => 'new'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Audit test browser',
        ]);
    }

    public function test_platform_admin_can_view_global_audit_directory(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Accra Audit Restaurant');

        $this->makeLog($owner, $business, 'order_created');
        $this->makeLog($admin, null, 'platform_restaurant_suspended');

        $count = AuditLog::count();

        $this->actingAs($admin)
            ->get(route('platform.audit-logs.index'))
            ->assertOk()
            ->assertSee('Platform Audit Logs')
            ->assertSee('Accra Audit Restaurant')
            ->assertSee('EES Platform')
            ->assertSee('Order Created');

        $this->assertSame($count, AuditLog::count());
    }

    public function test_platform_admin_can_filter_by_restaurant(): void
    {
        $admin = $this->admin();
        $ownerA = $this->owner();
        $ownerB = $this->owner();

        $businessA = $this->business($ownerA, 'Restaurant Alpha');
        $businessB = $this->business($ownerB, 'Restaurant Beta');

        $this->makeLog($ownerA, $businessA, 'order_created');
        $this->makeLog($ownerB, $businessB, 'payment_completed');

        $this->actingAs($admin)
            ->get(route('platform.audit-logs.index', [
                'business_id' => $businessA->id,
            ]))
            ->assertOk()
            ->assertSee('Restaurant Alpha')
            ->assertViewHas('logs', function ($logs) use ($businessA) {
                return $logs->getCollection()->isNotEmpty()
                    && $logs->getCollection()->every(
                        fn ($log) => (int) $log->business_id === (int) $businessA->id
                    );
            });
    }

    public function test_platform_admin_can_filter_by_action_and_user(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Filter Restaurant');

        $this->makeLog($owner, $business, 'order_created');
        $this->makeLog($admin, null, 'platform_restaurant_suspended');

        $this->actingAs($admin)
            ->get(route('platform.audit-logs.index', [
                'action' => 'order_created',
                'user_id' => $owner->id,
            ]))
            ->assertOk()
            ->assertSee('Order Created')
            ->assertViewHas('logs', function ($logs) use ($owner) {
                return $logs->getCollection()->isNotEmpty()
                    && $logs->getCollection()->every(
                        fn ($log) => $log->action === 'order_created'
                            && (int) $log->user_id === (int) $owner->id
                    );
            });
    }

    public function test_platform_admin_can_search_audit_descriptions(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Search Restaurant');

        AuditLog::create([
            'business_id' => $business->id,
            'user_id' => $owner->id,
            'action' => 'special_event',
            'description' => 'Unique searchable audit description',
        ]);

        $this->actingAs($admin)
            ->get(route('platform.audit-logs.index', [
                'search' => 'Unique searchable',
            ]))
            ->assertOk()
            ->assertSee('Unique searchable audit description');
    }

    public function test_platform_admin_can_view_audit_record_details(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Details Restaurant');

        $log = $this->makeLog($admin, $business, 'platform_restaurant_activated');
        $count = AuditLog::count();

        $this->actingAs($admin)
            ->get(route('platform.audit-logs.show', $log))
            ->assertOk()
            ->assertSee('Audit Record #' . $log->id)
            ->assertSee('Details Restaurant')
            ->assertSee('Previous values')
            ->assertSee('New values')
            ->assertSee('old')
            ->assertSee('new');

        $this->assertSame($count, AuditLog::count());
    }

    public function test_restaurant_owner_cannot_access_platform_audit_logs(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->get(route('platform.audit-logs.index'))
            ->assertForbidden();
    }

    public function test_guest_cannot_access_platform_audit_logs(): void
    {
        $this->get(route('platform.audit-logs.index'))
            ->assertRedirect();
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('platform.audit-logs.index', [
                'from' => '2026-11-20',
                'to' => '2026-11-10',
            ]))
            ->assertSessionHasErrors('to');
    }
}
