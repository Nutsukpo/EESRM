<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Business;
use Illuminate\Database\Eloquent\Builder;

trait ResolvesActiveBusiness
{
    protected function activeBusiness(): Business
    {
        $business = request()->attributes->get('activeBusiness')
            ?? (app()->bound('activeBusiness')
                ? app('activeBusiness')
                : null);

        abort_unless(
            $business instanceof Business,
            403,
            'An active business context is required.'
        );

        return $business;
    }

    protected function activeBusinessId(): int
    {
        return (int) $this->activeBusiness()->id;
    }

    protected function scopeToActiveBusiness(Builder $query): Builder
    {
        return $query->where(
            $query->getModel()->qualifyColumn('business_id'),
            $this->activeBusinessId()
        );
    }

    protected function assertSameBusiness($model): void
    {
        abort_unless(
            $model !== null
                && (int) $model->business_id === $this->activeBusinessId(),
            404
        );
    }
}
