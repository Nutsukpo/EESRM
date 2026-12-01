@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Platform Users</h1>
            <p class="text-muted mb-0">Manage user accounts across all restaurants.</p>
        </div>
        <a href="{{ route('platform.dashboard') }}" class="btn btn-outline-secondary">
            Back to dashboard
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <form method="GET" class="card card-body mb-4">
        <div class="row g-3">
            <div class="col-lg-4">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control"
                       value="{{ $filters['search'] ?? '' }}"
                       placeholder="Name, email or restaurant">
            </div>

            <div class="col-lg-2">
                <label class="form-label">Global role</label>
                <select name="role" class="form-select">
                    <option value="">All roles</option>
                    @foreach($roles as $role)
                        <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>
                            {{ ucfirst(str_replace('_', ' ', $role)) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-lg-2">
                <label class="form-label">Account status</label>
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </div>

            <div class="col-lg-2">
                <label class="form-label">Restaurant</label>
                <select name="business" class="form-select">
                    <option value="">All restaurants</option>
                    @foreach($businesses as $business)
                        <option value="{{ $business->id }}"
                            @selected((string)($filters['business'] ?? '') === (string)$business->id)>
                            {{ $business->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-lg-2 d-flex align-items-end gap-2">
                <button class="btn btn-primary flex-grow-1">Filter</button>
                <a href="{{ route('platform.users.index') }}"
                   class="btn btn-outline-secondary">Reset</a>
            </div>
        </div>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th>Global role</th>
                        <th>Restaurant memberships</th>
                        <th>Account status</th>
                        <th>Registered</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $user->name }}</div>
                                <small class="text-muted">{{ $user->email }}</small>
                            </td>
                            <td>{{ ucfirst(str_replace('_', ' ', $user->role)) }}</td>
                            <td>{{ $user->businesses_count }}</td>
                            <td>
                                @if($user->is_active)
                                    <span class="badge bg-success">Active</span>
                                @else
                                    <span class="badge bg-secondary">Inactive</span>
                                @endif
                            </td>
                            <td>{{ $user->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('platform.users.show', $user) }}"
                                   class="btn btn-sm btn-outline-primary">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                No users found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body">
            {{ $users->links() }}
        </div>
    </div>
</div>
@endsection
