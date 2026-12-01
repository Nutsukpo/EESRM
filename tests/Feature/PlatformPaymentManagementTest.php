<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlatformPaymentManagementTest extends TestCase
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
            'email' => strtolower(str_replace(' ', '', $name)) . '@example.com',
            'phone' => '0240000000',
            'address' => 'Accra, Ghana',
            'status' => 'active',
            'created_by' => $owner->id,
        ]);

        $owner->businesses()->attach($business->id, [
            'role' => 'owner',
            'is_default' => true,
        ]);

        return $business;
    }

    private function payment(
        Business $business,
        User $cashier,
        string $orderNumber,
        string $amount,
        string $method = 'cash',
        string $status = 'completed',
        ?Carbon $paidAt = null,
    ): Payment {
        $order = Order::create([
            'business_id' => $business->id,
            'order_number' => $orderNumber,
            'cashier_id' => $cashier->id,
            'order_type' => 'takeaway',
            'status' => 'pending',
            'payment_status' => $status === 'completed' ? 'paid' : 'unpaid',
            'subtotal' => $amount,
            'discount' => 0,
            'tax' => 0,
            'total' => $amount,
        ]);

        return Payment::create([
            'business_id' => $business->id,
            'order_id' => $order->id,
            'method' => $method,
            'amount' => $amount,
            'status' => $status,
            'payment_reference' => 'REF-' . $orderNumber,
            'received_by' => $cashier->id,
            'paid_at' => $paidAt ?? now(),
            'metadata' => [],
        ]);
    }

    public function test_platform_admin_can_view_global_payment_directory_and_statistics(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Sunrise Restaurant');
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->payment($business, $cashier, 'ORD-1001', '125.00');
        $this->payment($business, $cashier, 'ORD-1002', '50.00', 'card', 'failed');

        $this->actingAs($admin)
            ->get(route('platform.payments.index'))
            ->assertOk()
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 2)
            ->assertViewHas('statistics', function (array $statistics) {
                return $statistics['transactions'] === 2
                    && $statistics['completed'] === 1
                    && $statistics['pending'] === 0
                    && (float) $statistics['collected'] === 125.0;
            });
    }

    public function test_platform_admin_can_filter_payments_by_restaurant_method_status_cashier_and_date(): void
    {
        $admin = $this->admin();
        $ownerA = $this->owner();
        $ownerB = $this->owner();
        $businessA = $this->business($ownerA, 'Alpha Restaurant');
        $businessB = $this->business($ownerB, 'Beta Restaurant');
        $cashierA = User::factory()->create(['name' => 'Cashier Alpha', 'role' => 'cashier']);
        $cashierB = User::factory()->create(['name' => 'Cashier Beta', 'role' => 'cashier']);

        $matching = $this->payment(
            $businessA,
            $cashierA,
            'ORD-MATCH',
            '200.00',
            'mobile_money',
            'completed',
            now()->subDay()
        );

        $this->payment($businessA, $cashierA, 'ORD-OTHER-METHOD', '100.00', 'cash');
        $this->payment($businessB, $cashierB, 'ORD-OTHER-BUSINESS', '300.00', 'mobile_money');

        $this->actingAs($admin)
            ->get(route('platform.payments.index', [
                'business_id' => $businessA->id,
                'method' => 'mobile_money',
                'status' => 'completed',
                'user_id' => $cashierA->id,
                'from' => now()->subDays(2)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('payments', function ($payments) use ($matching) {
                return $payments->total() === 1
                    && $payments->getCollection()->first()->id === $matching->id;
            });
    }

    public function test_platform_admin_can_search_payments_by_reference_order_restaurant_or_cashier(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Searchable Restaurant');
        $cashier = User::factory()->create([
            'name' => 'Ama Cashier',
            'role' => 'cashier',
        ]);

        $payment = $this->payment($business, $cashier, 'ORD-SEARCH-01', '75.00');

        foreach (['REF-ORD-SEARCH-01', 'ORD-SEARCH-01', 'Searchable Restaurant', 'Ama Cashier'] as $term) {
            $this->actingAs($admin)
                ->get(route('platform.payments.index', ['search' => $term]))
                ->assertOk()
                ->assertViewHas('payments', function ($payments) use ($payment) {
                    return $payments->total() === 1
                        && $payments->getCollection()->first()->id === $payment->id;
                });
        }
    }

    public function test_revenue_summaries_count_only_completed_payments(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00'));

        try {
            $admin = $this->admin();
            $owner = $this->owner();
            $business = $this->business($owner, 'Revenue Restaurant');
            $cashier = User::factory()->create(['role' => 'cashier']);

            $this->payment($business, $cashier, 'ORD-TODAY', '100.00', 'cash', 'completed', now());
            $this->payment($business, $cashier, 'ORD-YESTERDAY', '50.00', 'card', 'completed', now()->subDay());
            $this->payment($business, $cashier, 'ORD-FAILED', '900.00', 'cash', 'failed', now());

            $this->actingAs($admin)
                ->get(route('platform.payments.revenue'))
                ->assertOk()
                ->assertViewHas('todayRevenue', fn ($value) => (float) $value === 100.0)
                ->assertViewHas('monthRevenue', fn ($value) => (float) $value === 100.0)
                ->assertViewHas('yearRevenue', fn ($value) => (float) $value === 150.0)
                ->assertViewHas('periodRevenue', fn ($value) => (float) $value === 150.0)
                ->assertViewHas('periodTransactions', 2)
                ->assertViewHas('restaurantPerformance', function ($rows) use ($business) {
                    return $rows->count() === 1
                        && (int) $rows->first()->id === $business->id
                        && (float) $rows->first()->revenue === 150.0;
                });
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_revenue_date_filters_apply_to_period_totals_and_breakdowns(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00'));

        try {
            $admin = $this->admin();
            $owner = $this->owner();
            $business = $this->business($owner, 'Period Restaurant');
            $cashier = User::factory()->create(['role' => 'cashier']);

            $this->payment($business, $cashier, 'ORD-IN-RANGE-1', '40.00', 'cash', 'completed', now());
            $this->payment($business, $cashier, 'ORD-IN-RANGE-2', '60.00', 'mobile_money', 'completed', now()->subDay());
            $this->payment($business, $cashier, 'ORD-OUT-OF-RANGE', '500.00', 'card', 'completed', now()->subDays(10));

            $this->actingAs($admin)
                ->get(route('platform.payments.revenue', [
                    'from' => now()->subDays(2)->toDateString(),
                    'to' => now()->toDateString(),
                ]))
                ->assertOk()
                ->assertViewHas('periodRevenue', fn ($value) => (float) $value === 100.0)
                ->assertViewHas('periodTransactions', 2)
                ->assertViewHas('dailyRevenue', fn ($rows) => $rows->sum('transaction_count') === 2)
                ->assertViewHas('methodBreakdown', fn ($rows) => $rows->count() === 2);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_platform_admin_can_view_payment_details_and_payment_and_order_audit_history(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'Payment Details Restaurant');
        $cashier = User::factory()->create(['role' => 'cashier']);
        $payment = $this->payment($business, $cashier, 'ORD-DETAIL-01', '85.00');

        AuditLog::create([
            'business_id' => $business->id,
            'user_id' => $cashier->id,
            'action' => 'sale_recorded',
            'auditable_type' => $payment->getMorphClass(),
            'auditable_id' => $payment->id,
            'description' => 'Payment audit entry',
        ]);

        AuditLog::create([
            'business_id' => $business->id,
            'user_id' => $cashier->id,
            'action' => 'order_updated',
            'auditable_type' => $payment->order->getMorphClass(),
            'auditable_id' => $payment->order_id,
            'description' => 'Order audit entry',
        ]);

        $this->actingAs($admin)
            ->get(route('platform.payments.show', $payment))
            ->assertOk()
            ->assertSee('Payment Details Restaurant')
            ->assertSee('ORD-DETAIL-01')
            ->assertSee('Payment audit entry')
            ->assertSee('Order audit entry');
    }

    public function test_platform_admin_can_export_filtered_payments_as_csv(): void
    {
        $admin = $this->admin();
        $owner = $this->owner();
        $business = $this->business($owner, 'CSV Restaurant');
        $cashier = User::factory()->create(['name' => 'CSV Cashier', 'role' => 'cashier']);

        $this->payment($business, $cashier, 'ORD-CSV-INCLUDE', '45.50', 'cash');
        $this->payment($business, $cashier, 'ORD-CSV-EXCLUDE', '90.00', 'card');

        $response = $this->actingAs($admin)
            ->get(route('platform.payments.export', ['method' => 'cash']));

        $response->assertOk()
            ->assertDownload();

        $csv = $response->streamedContent();

        $this->assertStringContainsString('ORD-CSV-INCLUDE', $csv);
        $this->assertStringContainsString('45.50', $csv);
        $this->assertStringNotContainsString('ORD-CSV-EXCLUDE', $csv);
    }

    public function test_restaurant_owner_cannot_access_platform_payment_management(): void
    {
        $owner = $this->owner();
        $business = $this->business($owner, 'Private Payments Restaurant');
        $cashier = User::factory()->create(['role' => 'cashier']);
        $payment = $this->payment($business, $cashier, 'ORD-PRIVATE-01', '30.00');

        $this->actingAs($owner)
            ->get(route('platform.payments.index'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('platform.payments.revenue'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('platform.payments.show', $payment))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('platform.payments.export'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_from_platform_payment_management(): void
    {
        $this->get(route('platform.payments.index'))
            ->assertRedirect(route('login'));

        $this->get(route('platform.payments.revenue'))
            ->assertRedirect(route('login'));
    }

    public function test_invalid_payment_filter_values_and_date_ranges_are_rejected(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('platform.payments.index', ['method' => 'bitcoin']))
            ->assertSessionHasErrors('method');

        $this->actingAs($admin)
            ->get(route('platform.payments.index', [
                'from' => '2026-12-20',
                'to' => '2026-12-10',
            ]))
            ->assertSessionHasErrors('to');

        $this->actingAs($admin)
            ->get(route('platform.payments.revenue', [
                'from' => '2026-12-20',
                'to' => '2026-12-10',
            ]))
            ->assertSessionHasErrors('to');
    }
}
