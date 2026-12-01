<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Business $businessA;
    private Business $businessB;
    private User $ownerA;
    private User $ownerB;
    private User $cashierA;
    private User $cashierB;

    private function createScenario(): void
    {
        $this->ownerA = User::factory()->create(['role' => 'owner']);
        $this->ownerB = User::factory()->create(['role' => 'owner']);
        $this->cashierA = User::factory()->create(['role' => 'cashier']);
        $this->cashierB = User::factory()->create(['role' => 'cashier']);

        $this->businessA = Business::create([
            'name' => 'Restaurant A',
            'slug' => 'restaurant-a-' . $this->ownerA->id,
            'status' => 'active',
            'created_by' => $this->ownerA->id,
        ]);

        $this->businessB = Business::create([
            'name' => 'Restaurant B',
            'slug' => 'restaurant-b-' . $this->ownerB->id,
            'status' => 'active',
            'created_by' => $this->ownerB->id,
        ]);

        foreach ([$this->businessA, $this->businessB] as $business) {
            Subscription::create([
                'business_id' => $business->id,
                'status' => 'grandfathered',
                'grandfathered_at' => now(),
                'grandfathered_reason' => 'Legacy restaurant fixture for feature tests.',
            ]);
        }

        $this->ownerA->businesses()->attach($this->businessA->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        $this->cashierA->businesses()->attach($this->businessA->id, [
            'role' => 'cashier',
            'is_default' => true,
        ]);

        $this->ownerB->businesses()->attach($this->businessB->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        $this->cashierB->businesses()->attach($this->businessB->id, [
            'role' => 'cashier',
            'is_default' => true,
        ]);

        $this->activateBusinessA();
    }

    private function activateBusinessA(): void
    {
        app()->instance('activeBusiness', $this->businessA);
    }

    private function makeOrder(
        Business $business,
        User $cashier,
        string $number
    ): Order {
        return Order::create([
            'business_id' => $business->id,
            'order_number' => $number,
            'cashier_id' => $cashier->id,
            'order_type' => 'takeaway',
            'status' => 'pending',
            'payment_status' => 'paid',
            'subtotal' => 100,
            'discount' => 0,
            'tax' => 0,
            'total' => 100,
        ]);
    }

    private function makePayment(
        Business $business,
        Order $order,
        User $cashier,
        string $reference
    ): Payment {
        return Payment::create([
            'business_id' => $business->id,
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => 100,
            'status' => 'completed',
            'payment_reference' => $reference,
            'received_by' => $cashier->id,
            'paid_at' => now(),
            'metadata' => [],
        ]);
    }

    private function makeMenuRecords(Business $business): array
    {
        $categoryId = DB::table('menu_categories')->insertGetId([
            'business_id' => $business->id,
            'name' => 'Category ' . $business->id,
            'description' => 'Tenant isolation test category',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = DB::table('menu_items')->insertGetId([
            'business_id' => $business->id,
            'menu_category_id' => $categoryId,
            'name' => 'Menu Item ' . $business->id,
            'description' => 'Tenant isolation test item',
            'price' => 100,
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$categoryId, $itemId];
    }

    public function test_owner_cannot_view_another_business_order(): void
    {
        $this->createScenario();

        $orderB = $this->makeOrder(
            $this->businessB,
            $this->cashierB,
            'TENANT-B-ORDER-SHOW'
        );

        $this->actingAs($this->ownerA)
            ->get(route('orders.show', $orderB))
            ->assertNotFound();
    }

    public function test_owner_cannot_edit_another_business_order(): void
    {
        $this->createScenario();

        $orderB = $this->makeOrder(
            $this->businessB,
            $this->cashierB,
            'TENANT-B-ORDER-EDIT'
        );

        $this->actingAs($this->ownerA)
            ->get(route('orders.edit', $orderB))
            ->assertNotFound();
    }

    public function test_owner_cannot_pay_for_another_business_order(): void
    {
        $this->createScenario();

        $orderB = $this->makeOrder(
            $this->businessB,
            $this->cashierB,
            'TENANT-B-ORDER-PAY'
        );

        $this->actingAs($this->ownerA)
            ->post(route('payments.store', $orderB), [
                'method' => 'cash',
                'amount' => '100.00',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('payments', [
            'order_id' => $orderB->id,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $orderB->id,
            'payment_status' => 'paid',
        ]);
    }

    public function test_owner_cannot_view_another_business_payment_receipt(): void
    {
        $this->createScenario();

        $orderB = $this->makeOrder(
            $this->businessB,
            $this->cashierB,
            'TENANT-B-RECEIPT-ORDER'
        );

        $paymentB = $this->makePayment(
            $this->businessB,
            $orderB,
            $this->cashierB,
            'TENANT-B-RECEIPT-REF'
        );

        $this->actingAs($this->ownerA)
            ->get(route('payments.receipt', $paymentB))
            ->assertNotFound();
    }

    public function test_owner_cannot_access_another_business_menu_item(): void
    {
        $this->createScenario();

        [, $itemB] = $this->makeMenuRecords($this->businessB);

        $this->actingAs($this->ownerA)
            ->get(route('menu-items.edit', $itemB))
            ->assertNotFound();
    }

    public function test_owner_cannot_access_another_business_category(): void
    {
        $this->createScenario();

        [$categoryB] = $this->makeMenuRecords($this->businessB);

        $this->actingAs($this->ownerA)
            ->get(route('categories.edit', $categoryB))
            ->assertNotFound();
    }

    public function test_owner_cannot_view_another_business_activity_log(): void
    {
        $this->createScenario();

        $logB = AuditLog::create([
            'business_id' => $this->businessB->id,
            'user_id' => $this->cashierB->id,
            'action' => 'tenant_test',
            'description' => 'Private activity from Restaurant B',
            'old_values' => null,
            'new_values' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Tenant isolation test',
        ]);

        $this->actingAs($this->ownerA)
            ->get(route('activity-logs.show', $logB))
            ->assertNotFound();
    }

    public function test_sales_report_does_not_show_another_business_payment(): void
    {
        $this->createScenario();

        $orderA = $this->makeOrder(
            $this->businessA,
            $this->cashierA,
            'TENANT-A-REPORT-ORDER'
        );

        $orderB = $this->makeOrder(
            $this->businessB,
            $this->cashierB,
            'TENANT-B-REPORT-ORDER'
        );

        $this->makePayment(
            $this->businessA,
            $orderA,
            $this->cashierA,
            'TENANT-A-REPORT-REF'
        );

        $this->makePayment(
            $this->businessB,
            $orderB,
            $this->cashierB,
            'TENANT-B-REPORT-PRIVATE-REF'
        );

        $this->actingAs($this->ownerA)
            ->get(route('reports.daily-sales'))
            ->assertOk()
            ->assertSee('TENANT-A-REPORT-REF')
            ->assertDontSee('TENANT-B-REPORT-PRIVATE-REF');
    }
}
