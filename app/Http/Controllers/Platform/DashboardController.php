<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $statistics = [
            'restaurants' => DB::table('businesses')->count(),
            'active_restaurants' => DB::table('businesses')
                ->where('status', 'active')->count(),
            'pending_restaurants' => DB::table('businesses')
                ->where('status', 'pending')->count(),
            'rejected_restaurants' => DB::table('businesses')
                ->where('status', 'rejected')->count(),
            'suspended_restaurants' => DB::table('businesses')
                ->where('status', 'suspended')->count(),
            'users' => DB::table('users')->count(),
            'owners' => DB::table('users')->where('role', 'owner')->count(),
            'orders' => DB::table('orders')->count(),
            'payments' => DB::table('payments')->count(),
            'sales' => (float) DB::table('payments')
                ->where('status', 'completed')
                ->sum('amount'),
        ];

        $recentBusinesses = DB::table('businesses')
            ->leftJoin('users', 'businesses.created_by', '=', 'users.id')
            ->select(
                'businesses.id',
                'businesses.name',
                'businesses.email',
                'businesses.status',
                'businesses.created_at',
                'users.name as owner_name',
                'users.email as owner_email'
            )
            ->latest('businesses.created_at')
            ->limit(10)
            ->get();

        return view('platform.dashboard', compact(
            'statistics',
            'recentBusinesses'
        ));
    }
}
