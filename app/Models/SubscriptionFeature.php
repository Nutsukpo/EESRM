<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SubscriptionFeature extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'value_type',
    ];

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(
            SubscriptionPlan::class,
            'subscription_plan_feature',
            'feature_id',
            'plan_id'
        )->withPivot('value')->withTimestamps();
    }
}
