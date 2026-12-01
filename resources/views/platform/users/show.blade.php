@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">User Profile</h1>
            <p class="text-muted mb-0">Platform-wide account information and activity.</p>
        </div>
        <a href="{{ route('platform.users.index') }}" class="btn btn-outline-secondary">
            Back to users
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="fw-bold">{{ $user->name }}</h5>
                    <p class="text-muted">{{ $user->email }}</p>

                    <p class="mb-2">
                        <strong>Global role:</strong>
                        {{ ucfirst(str_replace('_', ' ', $user->role)) }}
                    </p>

                    <p class="mb-2">
                        <strong>Status:</strong>
                        @if($user->is_active)
                            <span class="badge bg-success">Active</span>
                        @else
                            <span class="badge bg-secondary">Inactive</span>
                        @endif
                    </p>

                    <p class="mb-3">
                        <strong>Registered:</strong>
                        {{ $user->created_at?->format('d M Y H:i') }}
                    </p>

                    @if($user->id !== auth()->id())
                        <form method="POST"
                              action="{{ route('platform.users.status', $user) }}"
                              onsubmit="return confirm('Are you sure you want to change this account status?')">
                            @csrf
                            @method('PATCH')

                            <input type="hidden" name="is_active"
                                   value="{{ $user->is_active ? 0 : 1 }}">

                            @if($user->is_active)
                                <button class="btn btn-danger w-100">
                                    Deactivate account
                                </button>
                            @else
                                <button class="btn btn-success w-100">
                                    Activate account
                                </button>
                            @endif
                        </form>
                    @else
                        <div class="alert alert-info mb-0">
                            You cannot deactivate your own administrator account.
                        </div>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header fw-bold">Restaurant memberships</div>
                <div class="list-group list-group-flush">
                    @forelse($user->businesses as $business)
                        <div class="list-group-item">
                            <div class="fw-semibold">{{ $business->name }}</div>
                            <small class="text-muted">
                                Membership role: {{ ucfirst($business->pivot->role) }}
                            </small>
                            @if($business->pivot->is_default)
                                <span class="badge bg-light text-dark">Default</span>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-muted">
                            No restaurant memberships. This may be a platform administrator account.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card mb-4">
                <div class="card-header fw-bold">Activity performed by this user</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Action</th>
                                <th>Description</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($activities as $activity)
                                <tr>
                                    <td>{{ $activity->action }}</td>
                                    <td>{{ $activity->description }}</td>
                                    <td>{{ $activity->created_at?->format('d M Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-muted text-center py-3">
                                        No activity recorded for this user.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header fw-bold">Account audit history</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Action</th>
                                <th>Description</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($affectedRecords as $activity)
                                <tr>
                                    <td>{{ $activity->action }}</td>
                                    <td>{{ $activity->description }}</td>
                                    <td>{{ $activity->created_at?->format('d M Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-muted text-center py-3">
                                        No account changes recorded.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
