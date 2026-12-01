@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="page-heading mb-1">Platform Audit Logs</h1>
            <p class="page-description mb-0">
                Global activity history across EES Restaurant Manager.
            </p>
        </div>
        <span class="badge bg-dark px-3 py-2">Read-only audit records</span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="content-card p-3 h-100">
                <div class="text-secondary small">All activities</div>
                <div class="fs-3 fw-bold">{{ number_format($totalActivities) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="content-card p-3 h-100">
                <div class="text-secondary small">Activities today</div>
                <div class="fs-3 fw-bold">{{ number_format($todayActivities) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="content-card p-3 h-100">
                <div class="text-secondary small">EES platform activities</div>
                <div class="fs-3 fw-bold">{{ number_format($platformActivities) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="content-card p-3 h-100">
                <div class="text-secondary small">Restaurant activities</div>
                <div class="fs-3 fw-bold">{{ number_format($restaurantActivities) }}</div>
            </div>
        </div>
    </div>

    <div class="content-card p-3 p-lg-4 mb-4">
        <form method="GET" action="{{ route('platform.audit-logs.index') }}">
            <div class="row g-3">
                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label">Search</label>
                    <input type="text"
                           name="search"
                           class="form-control"
                           value="{{ $filters['search'] ?? '' }}"
                           placeholder="Description, user, IP, record...">
                </div>

                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label">Restaurant</label>
                    <select name="business_id" class="form-select">
                        <option value="">All restaurants and EES platform</option>
                        @foreach ($businesses as $business)
                            <option value="{{ $business->id }}"
                                @selected((string) ($filters['business_id'] ?? '') === (string) $business->id)>
                                {{ $business->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label">User</label>
                    <select name="user_id" class="form-select">
                        <option value="">All users</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}"
                                @selected((string) ($filters['user_id'] ?? '') === (string) $user->id)>
                                {{ $user->name }} — {{ $user->email }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label">Action</label>
                    <select name="action" class="form-select">
                        <option value="">All actions</option>
                        @foreach ($actions as $action)
                            <option value="{{ $action }}"
                                @selected(($filters['action'] ?? '') === $action)>
                                {{ \Illuminate\Support\Str::headline($action) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-xl-3">
                    <label class="form-label">From</label>
                    <input type="date" name="from" class="form-control"
                           value="{{ $filters['from'] ?? '' }}">
                </div>

                <div class="col-6 col-xl-3">
                    <label class="form-label">To</label>
                    <input type="date" name="to" class="form-control"
                           value="{{ $filters['to'] ?? '' }}">
                </div>

                <div class="col-12 col-xl-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-success flex-grow-1">
                        <i class="fa-solid fa-filter me-1"></i> Apply filters
                    </button>
                    <a href="{{ route('platform.audit-logs.index') }}"
                       class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <div class="content-card p-3 p-lg-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0">Activity history</h2>
            <span class="text-secondary small">
                {{ $logs->total() }} matching records
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Date & time</th>
                        <th>Actor</th>
                        <th>Restaurant / Scope</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP address</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="text-nowrap">
                                <div class="fw-semibold">
                                    {{ $log->created_at?->format('d M Y') ?? '—' }}
                                </div>
                                <small class="text-secondary">
                                    {{ $log->created_at?->format('H:i:s') ?? '' }}
                                </small>
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $log->user?->name ?? 'System / Deleted user' }}</div>
                                <small class="text-secondary">{{ $log->user?->email ?? '—' }}</small>
                            </td>
                            <td>
                                @if ($log->business)
                                    <span class="badge text-bg-primary">
                                        {{ $log->business->name }}
                                    </span>
                                @else
                                    <span class="badge text-bg-dark">EES Platform</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge text-bg-light border text-dark">
                                    {{ \Illuminate\Support\Str::headline($log->action) }}
                                </span>
                            </td>
                            <td style="min-width: 220px">
                                {{ \Illuminate\Support\Str::limit($log->description ?? 'No description', 100) }}
                            </td>
                            <td class="text-nowrap">{{ $log->ip_address ?? '—' }}</td>
                            <td>
                                <a href="{{ route('platform.audit-logs.show', $log) }}"
                                   class="btn btn-sm btn-outline-success">
                                    Details
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-5">
                                No audit records match your filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            {{ $logs->links() }}
        </div>
    </div>
</div>
@endsection
