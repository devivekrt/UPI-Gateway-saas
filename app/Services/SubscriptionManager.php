<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionManager
{
    public function startTrial(User $merchant, ?User $actor = null, string $reason = 'Merchant approved'): ?Subscription
    {
        return DB::transaction(function () use ($merchant, $actor, $reason) {
            $merchant = User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            if ($existing = $merchant->subscriptions()->latest('id')->first()) {
                return $existing;
            }
            $plan = Plan::trialPlan();
            if (! $plan) {
                if ($merchant->subscription_ends_at !== null) {
                    return null;
                }
                $merchant->update(['subscription_ends_at' => now()]);
                $cataloguePlan = Plan::published()->first() ?? Plan::oldest('id')->first();
                if (! $cataloguePlan) {
                    return null;
                }
                $sub = $merchant->subscriptions()->create(['plan_id' => $cataloguePlan->id, 'status' => 'awaiting_payment']);
                $this->event($sub, $actor, 'awaiting_payment', null, $reason);

                return $sub;
            }
            $now = now('UTC');
            $end = $merchant->subscription_ends_at ?? $now->copy()->addDays((int) config('saas.trial_days', 14));
            if ($merchant->subscription_ends_at === null) {
                $merchant->update(['subscription_ends_at' => $end->copy()->setTimezone(config('app.timezone'))]);
            }
            $sub = $merchant->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'trialing', 'starts_at' => $now, 'trial_starts_at' => $now, 'trial_ends_at' => $end, 'ends_at' => $end]);
            $this->event($sub, $actor, 'trial_started', null, $reason);

            return $sub;
        });
    }

    public function transition(User $merchant, User $actor, string $action, string $reason, ?Plan $plan = null, ?string $endsAt = null): Subscription
    {
        return DB::transaction(function () use ($merchant, $actor, $action, $reason, $plan, $endsAt) {
            $merchant = User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            if ($merchant->isAdmin()) {
                abort(403);
            }
            $sub = $merchant->subscriptions()->latest('id')->lockForUpdate()->first();
            if (! $sub) {
                $default = $plan ?? Plan::oldest('id')->firstOrFail();
                $sub = $merchant->subscriptions()->create(['plan_id' => $default->id, 'status' => $merchant->subscription_ends_at === null ? 'legacy_grandfathered' : 'active', 'starts_at' => now('UTC'), 'ends_at' => $merchant->subscription_ends_at]);
                $this->event($sub, $actor, 'legacy_import', null, 'Admin initiated subscription management');
            }
            $from = $sub->status;
            $changes = match ($action) {
                'activate' => ['status' => 'active', 'starts_at' => $sub->starts_at ?? now('UTC'), 'ends_at' => $endsAt ?? ($sub->ends_at?->isFuture() ? $sub->ends_at : now('UTC')->addMonth())],
                'suspend' => ['status' => 'suspended'],
                'cancel' => ['status' => 'cancelled', 'cancelled_at' => now('UTC')],
                'extend' => ['ends_at' => $endsAt] + ($sub->status === 'trialing' ? ['trial_ends_at' => $endsAt] : []),
                'plan' => ['plan_id' => $plan?->id],
                'past_due' => ['status' => 'past_due', 'grace_ends_at' => $endsAt],
                default => throw ValidationException::withMessages(['action' => 'Unsupported subscription action.']),
            };
            if ($action === 'extend' && (! $endsAt || ($sub->ends_at && $endsAt <= $sub->ends_at->toDateTimeString()))) {
                throw ValidationException::withMessages(['ends_at' => 'Extension must be later than current expiry.']);
            }
            if ($action === 'plan' && (! $plan || ! $plan->is_active)) {
                throw ValidationException::withMessages(['plan_id' => 'Choose an active plan.']);
            }
            if ($action === 'activate' && $endsAt === null && $from === 'trialing') {
                $changes['ends_at'] = $sub->ends_at;
            }
            $sub->fill($changes);
            $sub->version++;
            $sub->save();
            if (in_array($action, ['activate', 'extend'], true)) {
                $merchant->update(['subscription_ends_at' => $sub->ends_at]);
            }
            $this->event($sub, $actor, $action, $from, $reason, ['changes' => $changes]);

            return $sub;
        });
    }

    public function event(Subscription $sub, ?User $actor, string $type, ?string $from, string $reason, array $metadata = []): void
    {
        $sub->events()->create(['merchant_user_id' => $sub->merchant_user_id, 'actor_user_id' => $actor?->id, 'event_type' => $type, 'from_status' => $from, 'to_status' => $sub->status, 'reason' => $reason, 'metadata' => $metadata]);
    }
}
