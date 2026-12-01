<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $plan->exists ? 'Edit' : 'Create' }} Subscription Plan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-4" style="max-width: 900px">
    <a href="{{ route('platform.subscription-plans.index') }}" class="text-decoration-none">
        &larr; Back to subscription plans
    </a>
    <h1 class="h3 fw-bold mt-3 mb-4">
        {{ $plan->exists ? 'Edit subscription plan' : 'Create subscription plan' }}
    </h1>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $plan->exists
              ? route('platform.subscription-plans.update', $plan)
              : route('platform.subscription-plans.store') }}">
        @csrf
        @if($plan->exists)
            @method('PUT')
        @endif

        @php
            $monthly = $plan->prices->firstWhere('billing_interval', 'monthly');
            $annual = $plan->prices->firstWhere('billing_interval', 'annual');
            $selected = old('features', $plan->features->pluck('slug')->all());
        @endphp

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h2 class="h5 mb-3">Plan details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Plan name</label>
                        <input name="name" class="form-control" required
                               value="{{ old('name', $plan->name) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Unique slug</label>
                        <input name="slug" class="form-control" required
                               value="{{ old('slug', $plan->slug) }}"
                               placeholder="e.g. starter">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3">{{ old('description', $plan->description) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Display order</label>
                        <input type="number" min="0" name="sort_order" class="form-control"
                               value="{{ old('sort_order', $plan->sort_order ?? 0) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Status</label>
                        <select name="is_active" class="form-select">
                            <option value="1" @selected((string) old('is_active', $plan->exists ? (int) $plan->is_active : 1) === '1')>Active</option>
                            <option value="0" @selected((string) old('is_active', $plan->exists ? (int) $plan->is_active : 1) === '0')>Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h2 class="h5 mb-1">GHS pricing</h2>
                <p class="text-secondary small">Annual billing is priced at ten monthly payments.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Monthly price (GH₵)</label>
                        <input type="number" min="0.01" step="0.01" name="prices[monthly]"
                               class="form-control" required
                               value="{{ old('prices.monthly', $monthly?->amount) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Annual price (GH₵)</label>
                        <input type="number" min="0.01" step="0.01" name="prices[annual]"
                               class="form-control" required
                               value="{{ old('prices.annual', $annual?->amount) }}">
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h2 class="h5 mb-3">Plan features</h2>
                @forelse($features as $feature)
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox"
                               name="features[]" value="{{ $feature->slug }}"
                               id="feature_{{ $feature->id }}"
                               @checked(in_array($feature->slug, $selected, true))>
                        <label class="form-check-label" for="feature_{{ $feature->id }}">
                            <strong>{{ $feature->name }}</strong>
                            @if($feature->description)
                                <span class="d-block small text-secondary">{{ $feature->description }}</span>
                            @endif
                        </label>
                    </div>
                @empty
                    <p class="text-secondary mb-0">No feature catalogue entries are available.</p>
                @endforelse
            </div>
        </div>

        <button class="btn btn-success">
            {{ $plan->exists ? 'Save plan changes' : 'Create subscription plan' }}
        </button>
        <a href="{{ route('platform.subscription-plans.index') }}"
           class="btn btn-outline-secondary">Cancel</a>
    </form>
</main>
</body>
</html>
