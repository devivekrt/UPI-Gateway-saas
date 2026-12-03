<?php

namespace App\Services\Billing;

use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;

final class RenewalReminder
{
    public const WINDOW_DAYS = 7;

    private function __construct(
        public readonly CarbonImmutable $deadline,
        public readonly string $period,
        public readonly int $daysBefore,
    ) {}

    public static function upcoming(User $merchant, ?Subscription $subscription): ?self
    {
        if ($merchant->isAdmin() || ! $merchant->is_active || $merchant->approval_status !== 'approved') {
            return null;
        }

        [$date, $period] = match ($subscription?->status) {
            'trialing' => [$subscription->trial_ends_at, 'trial'],
            'past_due' => [$subscription->grace_ends_at, 'grace period'],
            'active', 'legacy_grandfathered' => [$subscription->ends_at, 'subscription'],
            null => [$merchant->subscription_ends_at, 'subscription'],
            default => [null, null],
        };
        $now = CarbonImmutable::now('UTC');
        if (! $date || $date->lte($now) || $date->gt($now->addDays(self::WINDOW_DAYS))) {
            return null;
        }

        return new self(CarbonImmutable::instance($date)->utc(), $period, $date->lte($now->addDay()) ? 1 : self::WINDOW_DAYS);
    }

    public function message(): string
    {
        return 'Your '.$this->period.' ends on '.$this->deadline->format('d M Y, H:i').' UTC.';
    }
}
