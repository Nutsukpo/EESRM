<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RestaurantApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:pending,active,rejected,suspended'],
        ]);

        $status = $filters['status'] ?? 'pending';

        $applications = Business::query()
            ->with('owner:id,name,email')
            ->where('status', $status)
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('owner', function ($owner) use ($search) {
                            $owner->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('platform.applications.index', compact('applications', 'filters'));
    }

    public function show(Business $business): View
    {
        $business->load([
            'owner:id,name,email',
            'approver:id,name,email',
            'rejector:id,name,email',
        ]);

        $auditLogs = AuditLog::query()
            ->where('auditable_type', $business->getMorphClass())
            ->where('auditable_id', $business->id)
            ->with('user:id,name,email')
            ->latest()
            ->limit(20)
            ->get();

        return view('platform.applications.show', compact('business', 'auditLogs'));
    }

    public function approve(Request $request, Business $business): RedirectResponse
    {
        if ($business->status !== 'pending') {
            return back()->withErrors([
                'application' => 'Only pending applications can be approved.',
            ]);
        }

        DB::transaction(function () use ($request, $business) {
            $oldStatus = $business->status;

            $business->update([
                'status' => 'active',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            AuditLog::create([
                'business_id' => null,
                'user_id' => $request->user()->id,
                'action' => 'platform_restaurant_application_approved',
                'auditable_type' => $business->getMorphClass(),
                'auditable_id' => $business->id,
                'description' => 'Platform administrator approved restaurant application "' . $business->name . '".',
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => 'active',
                    'approved_by' => $request->user()->id,
                    'approved_at' => now()->toDateTimeString(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()
            ->route('platform.applications.show', $business)
            ->with('success', 'Restaurant application approved. The owner can now sign in.');
    }

    public function reject(Request $request, Business $business): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        if ($business->status !== 'pending') {
            return back()->withErrors([
                'application' => 'Only pending applications can be rejected.',
            ]);
        }

        DB::transaction(function () use ($request, $business, $validated) {
            $business->update([
                'status' => 'rejected',
                'rejected_by' => $request->user()->id,
                'rejected_at' => now(),
                'rejection_reason' => $validated['rejection_reason'],
            ]);

            AuditLog::create([
                'business_id' => null,
                'user_id' => $request->user()->id,
                'action' => 'platform_restaurant_application_rejected',
                'auditable_type' => $business->getMorphClass(),
                'auditable_id' => $business->id,
                'description' => 'Platform administrator rejected restaurant application "' . $business->name . '".',
                'old_values' => ['status' => 'pending'],
                'new_values' => [
                    'status' => 'rejected',
                    'rejected_by' => $request->user()->id,
                    'rejected_at' => now()->toDateTimeString(),
                    'rejection_reason' => $validated['rejection_reason'],
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()
            ->route('platform.applications.show', $business)
            ->with('success', 'Restaurant application rejected. The decision and reason have been recorded.');
    }
}
