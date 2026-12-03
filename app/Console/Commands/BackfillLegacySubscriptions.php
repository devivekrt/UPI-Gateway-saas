<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Models\User;
use App\Services\SubscriptionManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillLegacySubscriptions extends Command
{
    protected $signature = 'saas:backfill-legacy {--apply} {--reviewed-by=} {--reason=}';

    protected $description = 'Preview or explicitly apply grandfathered subscriptions for approved merchants with null legacy expiry';

    public function handle(SubscriptionManager $manager): int
    {
        $query = User::where('role', 'merchant')->where('is_active', true)->where('approval_status', 'approved')->whereNull('subscription_ends_at')->whereDoesntHave('subscriptions');
        $this->info('Eligible merchants: '.$query->count());
        if (! $this->option('apply')) {
            $this->line('Dry run. Pass --apply --reviewed-by=<admin email> --reason=<review reason> after reviewing eligibility.');

            return self::SUCCESS;
        }
        $actor = User::where('email', $this->option('reviewed-by'))->where('role', 'admin')->first();
        $reason = trim((string) $this->option('reason'));
        if (! $actor || strlen($reason) < 10) {
            $this->error('An existing admin email and a review reason of at least 10 characters are required.');

            return self::FAILURE;
        }
        $plan = Plan::oldest('id')->firstOrFail();
        $count = 0;
        $query->orderBy('id')->chunkById(100, function ($merchants) use ($manager, $actor, $reason, $plan, &$count) {
            foreach ($merchants as $merchant) {
                DB::transaction(function () use ($merchant, $manager, $actor, $reason, $plan, &$count) {
                    $locked = User::whereKey($merchant->id)->lockForUpdate()->firstOrFail();
                    if ($locked->role !== 'merchant' || ! $locked->is_active || $locked->approval_status !== 'approved' || $locked->subscription_ends_at !== null || $locked->subscriptions()->exists()) {
                        return;
                    }
                    $sub = $locked->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'legacy_grandfathered', 'starts_at' => now('UTC')]);
                    $manager->event($sub, $actor, 'legacy_backfill', null, $reason);
                    $count++;
                });
            }
        });
        $this->info("Created {$count} grandfathered subscriptions.");

        return self::SUCCESS;
    }
}
