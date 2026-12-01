<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subscription Plans | EES Restaurant Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <a href="{{ route('platform.dashboard') }}" class="text-decoration-none">&larr; Platform dashboard</a>
            <h1 class="h3 fw-bold mt-2">Subscription plans</h1>
            <p class="text-secondary mb-0">Manage EES Restaurant Manager plans and GHS pricing.</p>
        </div>
        <a href="{{ route('platform.subscription-plans.create') }}" class="btn btn-success">
            Create plan
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3">
        @forelse($plans as $plan)
            @php
                $monthly = $plan->prices->firstWhere('billing_interval', 'monthly');
                $annual = $plan->prices->firstWhere('billing_interval', 'annual');
            @endphp
            <div class="col-md-6 col-xl-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <h2 class="h5 fw-bold">{{ $plan->name }}</h2>
                            <span class="badge {{ $plan->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ $plan->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </div>
                        <p class="text-secondary small">{{ $plan->description }}</p>

                        <div class="mb-2">
                            <div class="text-secondary small">Monthly</div>
                            <div class="fs-4 fw-bold">
                                GH₵{{ $monthly ? number_format((float) $monthly->amount, 2) : '—' }}
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="text-secondary small">Annual</div>
                            <div class="fs-5 fw-semibold">
                                GH₵{{ $annual ? number_format((float) $annual->amount, 2) : '—' }}
                            </div>
                            <div class="small text-success">Two months free compared with monthly billing</div>
                        </div>

                        <div class="small text-secondary mb-2">
                            {{ $plan->subscriptions_count }} subscription record(s)
                        </div>

                        <h3 class="small fw-bold">Included features</h3>
                        <ul class="small ps-3">
                            @forelse($plan->features as $feature)
                                <li>{{ $feature->name }}</li>
                            @empty
                                <li>No features configured</li>
                            @endforelse
                        </ul>
                    </div>
                    <div class="card-footer bg-white border-0 d-flex gap-2">
                        <a href="{{ route('platform.subscription-plans.edit', $plan) }}"
                           class="btn btn-outline-primary btn-sm">Edit plan</a>

                        <form method="POST"
                              action="{{ route('platform.subscription-plans.status', $plan) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $plan->is_active ? 0 : 1 }}">
                            <button class="btn btn-sm {{ $plan->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                    onclick="return confirm('Change this plan status?')">
                                {{ $plan->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-info">No subscription plans have been created yet.</div>
            </div>
        @endforelse
    </div>
</main>
</body>
</html>
