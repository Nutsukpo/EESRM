<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RestaurantController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:pending,active,rejected,suspended'],
        ]);

        $restaurants = Business::query()
            ->with('owner:id,name,email')
            ->withCount(['users', 'menuItems', 'orders', 'payments'])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('businesses.name', 'like', "%{$search}%")
                        ->orWhere('businesses.email', 'like', "%{$search}%")
                        ->orWhere('businesses.phone', 'like', "%{$search}%")
                        ->orWhereHas('owner', function ($owner) use ($search) {
                            $owner->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) => $query->where('businesses.status', $status)
            )
            ->latest('businesses.created_at')
            ->paginate(15)
            ->withQueryString();

        return view('platform.restaurants.index', compact('restaurants', 'filters'));
    }

    public function show(Business $business): View
    {
        $business->load('owner:id,name,email');
        $business->loadCount([
            'users',
            'menuCategories',
            'menuItems',
            'orders',
            'payments',
        ]);

        $sales = (float) $business->orders()
            ->where('payment_status', 'paid')
            ->sum('total');

        $recentOrders = $business->orders()
            ->with('cashier:id,name')
            ->latest()
            ->limit(10)
            ->get();

        $recentPayments = $business->payments()
            ->with(['receivedBy:id,name', 'order:id,order_number'])
            ->latest()
            ->limit(10)
            ->get();

        return view('platform.restaurants.show', compact(
            'business',
            'sales',
            'recentOrders',
            'recentPayments'
        ));
    }

    public function updateStatus(Request $request, Business $business): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended'],
        ]);

        $newStatus = $validated['status'];
        $oldStatus = $business->status;

        if (! in_array($oldStatus, ['active', 'suspended'], true)) {
            return back()->withErrors([
                'status' => 'Pending and rejected applications must be handled through Restaurant Applications.',
            ]);
        }

        if (
            ! (
                ($oldStatus === 'active' && $newStatus === 'suspended') ||
                ($oldStatus === 'suspended' && $newStatus === 'active')
            )
        ) {
            return back()->withErrors([
                'status' => 'Only active restaurants can be suspended, and only suspended restaurants can be reactivated.',
            ]);
        }

        if ($oldStatus === $newStatus) {
            return back()->with('status', "Restaurant is already {$newStatus}.");
        }

        DB::transaction(function () use ($business, $oldStatus, $newStatus) {
            $business->update(['status' => $newStatus]);

            AuditLog::create([
                'business_id' => null,
                'user_id' => auth()->id(),
                'action' => $newStatus === 'suspended'
                    ? 'platform_restaurant_suspended'
                    : 'platform_restaurant_activated',
                'auditable_type' => $business->getMorphClass(),
                'auditable_id' => $business->id,
                'description' => sprintf(
                    'Platform administrator changed restaurant "%s" status from %s to %s.',
                    $business->name,
                    $oldStatus,
                    $newStatus
                ),
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $newStatus],
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 2000),
            ]);
        });

        return redirect()
            ->route('platform.restaurants.show', $business)
            ->with('success', "Restaurant {$newStatus} successfully.");
    }
}
