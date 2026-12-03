<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['trial_eligible' => 'boolean', 'is_active' => 'boolean'];
    }

    public function scopePublished($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeCatalogue($query)
    {
        return $query->published()->with(['prices' => fn ($prices) => $prices->where('is_current', true)->orderBy('interval')]);
    }

    public static function trialPlan(): ?self
    {
        return self::published()->where('trial_eligible', true)->first();
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function limit(string $feature): mixed
    {
        return $this->entitlements->firstWhere('feature_key', $feature)?->value;
    }
}
