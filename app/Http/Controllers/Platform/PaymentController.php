<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    /**
     * Global payment transaction directory.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'method' => ['nullable', Rule::in(['cash', 'mobile_money', 'card'])],
            'status' => ['nullable', Rule::in(['pending', 'completed', 'failed', 'refunded'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $query = $this->filteredPayments($filters)
            ->with([
                'business:id,name',
                'order:id,order_number,total,payment_status',
                'receivedBy:id,name,email',
            ]);

        $payments = $query
            ->orderByDesc('payments.created_at')
            ->orderByDesc('payments.id')
            ->paginate(25)
            ->withQueryString();

        $businesses = Business::orderBy('name')->get(['id', 'name']);

        $cashiers = User::whereIn(
            'id',
            Payment::whereNotNull('received_by')->select('received_by')->distinct()
        )->orderBy('name')->get(['id', 'name']);

        $statistics = [
            'transactions' => Payment::count(),
            'completed' => Payment::where('status', 'completed')->count(),
            'pending' => Payment::where('status', 'pending')->count(),
            'collected' => (float) Payment::where('status', 'completed')->sum('amount'),
        ];

        return view('platform.payments.index', compact(
            'payments',
            'filters',
            'businesses',
            'cashiers',
            'statistics'
        ));
    }

    /**
     * Global revenue overview.
     *
     * Revenue is based on completed payment records, not order totals.
     * It represents restaurant collections, not EES platform income.
     */
    public function revenue(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $yearStart = now()->startOfYear()->toDateString();

        $completed = Payment::query()->where('payments.status', 'completed');

        $todayRevenue = (clone $completed)
            ->whereDate('paid_at', $today)
            ->sum('amount');

        $monthRevenue = (clone $completed)
            ->whereBetween('paid_at', [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ])
            ->sum('amount');

        $yearRevenue = (clone $completed)
            ->whereBetween('paid_at', [
                now()->startOfYear(),
                now()->endOfYear(),
            ])
            ->sum('amount');

        $periodQuery = (clone $completed);

        if (!empty($filters['from'])) {
            $periodQuery->whereDate('paid_at', '>=', $filters['from']);
        }

        if (!empty($filters['to'])) {
            $periodQuery->whereDate('paid_at', '<=', $filters['to']);
        }

        $periodRevenue = (float) (clone $periodQuery)->sum('amount');
        $periodTransactions = (clone $periodQuery)->count();

        $restaurantPerformance = (clone $periodQuery)
            ->join('businesses', 'payments.business_id', '=', 'businesses.id')
            ->select(
                'businesses.id',
                'businesses.name',
                DB::raw('COUNT(payments.id) as transaction_count'),
                DB::raw('SUM(payments.amount) as revenue')
            )
            ->groupBy('businesses.id', 'businesses.name')
            ->orderByDesc('revenue')
            ->get();

        $dailyRevenue = (clone $periodQuery)
            ->selectRaw('DATE(paid_at) as revenue_date')
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('SUM(amount) as revenue')
            ->whereNotNull('paid_at')
            ->groupBy(DB::raw('DATE(paid_at)'))
            ->orderByDesc('revenue_date')
            ->limit(31)
            ->get();

        $methodBreakdown = (clone $periodQuery)
            ->select('method')
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('SUM(amount) as revenue')
            ->groupBy('method')
            ->orderByDesc('revenue')
            ->get();

        return view('platform.payments.revenue', compact(
            'filters',
            'todayRevenue',
            'monthRevenue',
            'yearRevenue',
            'periodRevenue',
            'periodTransactions',
            'restaurantPerformance',
            'dailyRevenue',
            'methodBreakdown'
        ));
    }

    /**
     * View one payment and its related audit history.
     */
    public function show(Payment $payment): View
    {
        $payment->load([
            'business:id,name,email,phone',
            'order.items',
            'receivedBy:id,name,email',
        ]);

        $auditLogs = AuditLog::query()
            ->with('user:id,name,email')
            ->where(function ($query) use ($payment) {
                $query->where(function ($paymentQuery) use ($payment) {
                    $paymentQuery
                        ->where('auditable_type', $payment->getMorphClass())
                        ->where('auditable_id', $payment->id);
                });

                if ($payment->order) {
                    $query->orWhere(function ($orderQuery) use ($payment) {
                        $orderQuery
                            ->where('auditable_type', $payment->order->getMorphClass())
                            ->where('auditable_id', $payment->order->id);
                    });
                }
            })
            ->latest()
            ->get();

        return view('platform.payments.show', compact('payment', 'auditLogs'));
    }

    /**
     * Export the currently filtered payment directory as CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'business_id' => ['nullable', 'integer', 'exists:businesses,id'],
            'method' => ['nullable', Rule::in(['cash', 'mobile_money', 'card'])],
            'status' => ['nullable', Rule::in(['pending', 'completed', 'failed', 'refunded'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $payments = $this->filteredPayments($filters)
            ->with([
                'business:id,name',
                'order:id,order_number',
                'receivedBy:id,name,email',
            ])
            ->orderBy('payments.created_at')
            ->get();

        $filename = 'ees-platform-payments-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($payments) {
            $output = fopen('php://output', 'w');

            // UTF-8 BOM helps spreadsheet applications recognize the file.
            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'Payment ID',
                'Restaurant',
                'Order Number',
                'Payment Method',
                'Amount (GHS)',
                'Status',
                'Payment Reference',
                'Received By',
                'Paid At',
                'Recorded At',
            ]);

            foreach ($payments as $payment) {
                fputcsv($output, [
                    $payment->id,
                    $payment->business?->name ?? '',
                    $payment->order?->order_number ?? '',
                    $payment->method,
                    number_format((float) $payment->amount, 2, '.', ''),
                    $payment->status,
                    $payment->payment_reference,
                    $payment->receivedBy?->name ?? '',
                    $payment->paid_at?->format('Y-m-d H:i:s') ?? '',
                    $payment->created_at?->format('Y-m-d H:i:s') ?? '',
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Shared filter logic for directory and CSV export.
     */
    private function filteredPayments(array $filters): Builder
    {
        return Payment::query()
            ->when($filters['business_id'] ?? null, function ($query, $businessId) {
                $query->where('payments.business_id', $businessId);
            })
            ->when($filters['method'] ?? null, function ($query, $method) {
                $query->where('payments.method', $method);
            })
            ->when($filters['status'] ?? null, function ($query, $status) {
                $query->where('payments.status', $status);
            })
            ->when($filters['user_id'] ?? null, function ($query, $userId) {
                $query->where('payments.received_by', $userId);
            })
            ->when($filters['from'] ?? null, function ($query, $from) {
                $query->whereDate(
                    DB::raw('COALESCE(payments.paid_at, payments.created_at)'),
                    '>=',
                    $from
                );
            })
            ->when($filters['to'] ?? null, function ($query, $to) {
                $query->whereDate(
                    DB::raw('COALESCE(payments.paid_at, payments.created_at)'),
                    '<=',
                    $to
                );
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery
                        ->where('payments.payment_reference', 'like', "%{$search}%")
                        ->orWhereHas('business', function ($businessQuery) use ($search) {
                            $businessQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('order', function ($orderQuery) use ($search) {
                            $orderQuery->where('order_number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('receivedBy', function ($userQuery) use ($search) {
                            $userQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            });
    }
}
