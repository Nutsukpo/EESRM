<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'action' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:from',
            ],
        ]);

        $query = AuditLog::query()
            ->with(['user:id,name,email', 'business:id,name']);

        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($builder) use ($search) {
                $builder->where('description', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('auditable_type', 'like', "%{$search}%")
                    ->orWhere('auditable_id', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($user) use ($search) {
                        $user->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('business', function ($business) use ($search) {
                        $business->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['business_id'])) {
            $query->where('business_id', $filters['business_id']);
        }

        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'] . ' 00:00:00');
        }

        if (!empty($filters['to'])) {
            $query->where('created_at', '<', date(
                'Y-m-d 00:00:00',
                strtotime($filters['to'] . ' +1 day')
            ));
        }

        $logs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $actions = AuditLog::query()
            ->whereNotNull('action')
            ->where('action', '!=', '')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        $businessIds = AuditLog::query()
            ->whereNotNull('business_id')
            ->distinct()
            ->pluck('business_id');

        $businesses = Business::query()
            ->whereIn('id', $businessIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $userIds = AuditLog::query()
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        $users = User::query()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $totalActivities = AuditLog::count();
        $todayActivities = AuditLog::whereDate('created_at', today())->count();
        $platformActivities = AuditLog::whereNull('business_id')->count();
        $restaurantActivities = AuditLog::whereNotNull('business_id')->count();

        return view('platform.audit-logs.index', compact(
            'logs',
            'filters',
            'actions',
            'businesses',
            'users',
            'totalActivities',
            'todayActivities',
            'platformActivities',
            'restaurantActivities'
        ));
    }

    public function show(AuditLog $log): View
    {
        $log->load([
            'user:id,name,email',
            'business:id,name',
            'auditable',
        ]);

        return view('platform.audit-logs.show', compact('log'));
    }
}
