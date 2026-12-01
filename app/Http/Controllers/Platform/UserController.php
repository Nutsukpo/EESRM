<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'role' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:active,inactive'],
            'business' => ['nullable', 'integer', 'exists:businesses,id'],
            'membership_role' => ['nullable', 'string', 'max:50'],
        ]);

        $users = User::query()
            ->with(['businesses:id,name'])
            ->withCount('businesses')
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('businesses', function ($business) use ($search) {
                            $business->where('businesses.name', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                $filters['role'] ?? null,
                fn ($query, $role) => $query->where('role', $role)
            )
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) => $query->where(
                    'is_active',
                    $status === 'active'
                )
            )
            ->when(
                $filters['business'] ?? null,
                fn ($query, $businessId) => $query->whereHas(
                    'businesses',
                    fn ($business) => $business->where('businesses.id', $businessId)
                )
            )
            ->when(
                $filters['membership_role'] ?? null,
                fn ($query, $role) => $query->whereHas(
                    'businesses',
                    fn ($business) => $business->wherePivot('role', $role)
                )
            )
            ->latest('users.created_at')
            ->paginate(20)
            ->withQueryString();

        $businesses = \App\Models\Business::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $roles = User::query()
            ->select('role')
            ->whereNotNull('role')
            ->distinct()
            ->orderBy('role')
            ->pluck('role');

        return view('platform.users.index', compact(
            'users',
            'filters',
            'businesses',
            'roles'
        ));
    }

    public function show(User $user): View
    {
        $user->load([
            'businesses' => fn ($query) => $query->orderBy('businesses.name'),
        ]);

        $activities = AuditLog::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(30)
            ->get();

        $affectedRecords = AuditLog::query()
            ->where('auditable_type', $user->getMorphClass())
            ->where('auditable_id', $user->id)
            ->latest()
            ->limit(30)
            ->get();

        return view('platform.users.show', compact(
            'user',
            'activities',
            'affectedRecords'
        ));
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $newStatus = (bool) $validated['is_active'];
        $oldStatus = (bool) $user->is_active;

        if ($user->id === $request->user()->id && !$newStatus) {
            return back()->withErrors([
                'account' => 'You cannot deactivate your own platform administrator account.',
            ]);
        }

        if ($oldStatus === $newStatus) {
            return back()->with('status', 'The account already has that status.');
        }

        DB::transaction(function () use ($user, $newStatus, $oldStatus) {
            $user->update(['is_active' => $newStatus]);

            AuditLog::create([
                'business_id' => null,
                'user_id' => auth()->id(),
                'action' => $newStatus
                    ? 'platform_user_activated'
                    : 'platform_user_deactivated',
                'auditable_type' => $user->getMorphClass(),
                'auditable_id' => $user->id,
                'description' => sprintf(
                    'Platform administrator %s account for %s (%s).',
                    $newStatus ? 'activated' : 'deactivated',
                    $user->name,
                    $user->email
                ),
                'old_values' => ['is_active' => $oldStatus],
                'new_values' => ['is_active' => $newStatus],
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 2000),
            ]);
        });

        return redirect()
            ->route('platform.users.show', $user)
            ->with('success', 'User account status updated successfully.');
    }
}
