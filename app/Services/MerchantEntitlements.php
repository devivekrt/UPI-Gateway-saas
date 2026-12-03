<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantEntitlements
{
    private array $subscriptionCache = [];

    public function subscription(User $merchant): ?Subscription
    {
        if (! array_key_exists($merchant->id, $this->subscriptionCache)) {
            $this->subscriptionCache[$merchant->id] = $merchant->subscriptions()->with('plan.entitlements')->latest('id')->first();
        }

        return $this->subscriptionCache[$merchant->id];
    }

    public function plan(User $merchant): array
    {
        $subscription = $this->subscription($merchant);

        return ['name' => $subscription?->status === 'awaiting_payment' ? 'No active plan'
            : ($subscription?->plan?->name ?? config('saas.plans.full.name', 'Full access'))];
    }

    public function status(User $merchant): string
    {
        if ($merchant->isAdmin()) {
            return 'active';
        }
        if ($merchant->approval_status !== 'approved') {
            return $merchant->approval_status;
        }
        $sub = $this->subscription($merchant);
        if (! $sub) {
            return $merchant->subscription_ends_at === null ? 'legacy_grandfathered' : ($merchant->subscription_ends_at->isFuture() ? 'active' : 'expired');
        }
        if ($sub->status === 'suspended') {
            return 'suspended';
        }
        if ($sub->status === 'legacy_grandfathered') {
            return $sub->ends_at && $sub->ends_at->isPast() ? 'expired' : 'legacy_grandfathered';
        }
        if ($sub->status === 'trialing') {
            return $sub->trial_ends_at?->isFuture() ? 'trialing' : 'expired';
        }
        if ($sub->status === 'active') {
            return $sub->ends_at?->isFuture() ? 'active' : 'expired';
        }
        if ($sub->status === 'past_due') {
            return $sub->grace_ends_at?->isFuture() ? 'grace' : 'expired';
        }

        return $sub->status;
    }

    public function canCreate(User $merchant): bool
    {
        return $merchant->is_active && in_array($this->status($merchant), ['active', 'trialing', 'grace', 'legacy_grandfathered'], true);
    }

    public function canPrepareAccount(User $merchant): bool
    {
        return $merchant->is_active && $merchant->approval_status !== 'rejected' && in_array($this->status($merchant), ['active', 'trialing', 'grace', 'legacy_grandfathered', 'pending'], true);
    }

    public function value(User $merchant, string $feature, mixed $legacyDefault = null): mixed
    {
        $sub = $this->subscription($merchant);

        return $sub ? $sub->plan?->limit($feature) : $legacyDefault;
    }

    public function assertFeature(User $merchant, string $feature, bool $legacyDefault = true): void
    {
        if (! $this->value($merchant, $feature, $legacyDefault)) {
            throw ValidationException::withMessages(['subscription' => "{$feature} is not available on your plan."]);
        }
    }

    public function assertCanCreateOrder(User $merchant, ?DateTimeInterface $at = null): void
    {
        if (! $this->canCreate($merchant)) {
            throw ValidationException::withMessages(['subscription' => $merchant->approval_status === 'pending' ? 'Your account is awaiting administrator approval.' : 'Live payments are unavailable. Contact the platform administrator.']);
        }
        $limit = $this->value($merchant, 'monthly_orders');
        if ($limit !== null && $this->monthUsage($merchant, 'monthly_orders', $at) >= (int) $limit) {
            throw ValidationException::withMessages(['subscription' => 'Monthly order quota reached.']);
        }
    }

    public function assertCanAddAccount(User $merchant): void
    {
        if (! $this->canPrepareAccount($merchant)) {
            throw ValidationException::withMessages(['subscription' => 'Account setup is unavailable. Contact the platform administrator.']);
        }
        $limit = $this->value($merchant, 'active_accounts');
        if ($limit !== null && $merchant->paymentAccounts()->where('is_active', true)->count() >= (int) $limit) {
            throw ValidationException::withMessages(['subscription' => 'Active payment account limit reached.']);
        }
    }

    // Quota periods are UTC calendar months. Legacy order timestamps use the
    // configured application timezone, so translate the query window only.
    private function period(?DateTimeInterface $at): array
    {
        $instant = $at ? CarbonImmutable::instance($at)->utc() : CarbonImmutable::now('UTC');
        $start = $instant->startOfMonth();

        return [$start, $start->modify('first day of next month')];
    }

    private function legacyOrders(User $merchant, CarbonImmutable $start, CarbonImmutable $end)
    {
        $zone = config('app.timezone', 'UTC');

        return $merchant->orders()->where('environment', Order::LIVE)
            ->where('created_at', '>=', $start->setTimezone($zone)->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $end->setTimezone($zone)->format('Y-m-d H:i:s'));
    }

    public function monthUsage(User $merchant, string $feature, ?DateTimeInterface $at = null): int
    {
        [$start, $end] = $this->period($at);
        $used = DB::table('usage_counters')->where('merchant_user_id', $merchant->id)->where('feature_key', $feature)->where('period_start', $start)->value('used');
        if ($used !== null) {
            return (int) $used;
        }

        return $feature === 'monthly_orders' ? $this->legacyOrders($merchant, $start, $end)->count() : 0;
    }

    // The caller holds the merchant row lock inside the creation transaction.
    public function record(User $merchant, string $feature, string $sourceType, string $sourceId, ?DateTimeInterface $at = null): void
    {
        [$start, $end] = $this->period($at);
        $counter = DB::table('usage_counters')->where('merchant_user_id', $merchant->id)->where('feature_key', $feature)->where('period_start', $start)->lockForUpdate()->first();
        $existing = ! $counter && $feature === 'monthly_orders' ? $this->legacyOrders($merchant, $start, $end)->where('id', '!=', $sourceId)->count() : 0;
        $id = $counter?->id ?? DB::table('usage_counters')->insertGetId(['merchant_user_id' => $merchant->id, 'feature_key' => $feature, 'period_start' => $start, 'period_end' => $end, 'used' => $existing, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $inserted = DB::table('usage_events')->insertOrIgnore(['merchant_user_id' => $merchant->id, 'usage_counter_id' => $id, 'feature_key' => $feature, 'source_type' => $sourceType, 'source_id' => $sourceId, 'quantity' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        if ($inserted) {
            DB::table('usage_counters')->where('id', $id)->increment('used');
        }
    }
}
