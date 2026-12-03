<?php

namespace App\Console\Commands;

use App\Mail\SubscriptionRenewalReminder;
use App\Models\User;
use App\Services\Billing\RenewalReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendSubscriptionReminders extends Command
{
    protected $signature = 'billing:send-renewal-reminders';

    protected $description = 'Email approved merchants approaching the end of their trial, subscription or grace period';

    public function handle(): int
    {
        $mailer = config('mail.default');
        if (in_array(config("mail.mailers.$mailer.transport"), ['log', 'array'], true)) {
            $this->info('Renewal emails are paused while a local-only mail transport is selected.');

            return self::SUCCESS;
        }

        $now = now('UTC');
        $range = [$now, $now->copy()->addDays(RenewalReminder::WINDOW_DAYS)];
        // Legacy users have a local-time cutoff; subscription timestamps are stored in UTC.
        $localRange = array_map(fn ($date) => $date->copy()->setTimezone(config('app.timezone')), $range);
        $failed = 0;
        User::where('role', 'merchant')->where('is_active', true)->where('approval_status', 'approved')
            ->where(function ($query) use ($range, $localRange) {
                $query->whereHas('subscriptions', fn ($sub) => $sub->where(function ($dates) use ($range) {
                    $dates->whereBetween('ends_at', $range)->orWhereBetween('trial_ends_at', $range)->orWhereBetween('grace_ends_at', $range);
                }))->orWhere(fn ($legacy) => $legacy->whereDoesntHave('subscriptions')->whereBetween('subscription_ends_at', $localRange));
            })->select('id')->chunkById(200, function ($merchants) use (&$failed) {
                foreach ($merchants as $merchant) {
                    try {
                        Cache::lock('billing:renewal:'.$merchant->id, 300)->get(fn () => $this->sendIfDue($merchant->id));
                    } catch (Throwable $e) {
                        report($e);
                        $failed++;
                    }
                }
            });

        if ($failed) {
            $this->error("Could not deliver $failed reminder(s). The next run will retry eligible windows.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function sendIfDue(int $merchantId): void
    {
        $merchant = User::find($merchantId);
        if (! $merchant) {
            return;
        }
        $reminder = RenewalReminder::upcoming($merchant, $merchant->subscriptions()->latest('id')->first());
        if (! $reminder) {
            return;
        }
        $window = ['merchant_user_id' => $merchantId, 'deadline' => $reminder->deadline->toDateTimeString(), 'days_before' => $reminder->daysBefore];
        $deliveries = DB::table('subscription_reminder_deliveries');
        $deliveries->insertOrIgnore($window);
        $delivery = $deliveries->where($window)->sole();
        if ($delivery->sent_at !== null) {
            return;
        }

        Mail::to($merchant->email)->send(new SubscriptionRenewalReminder($reminder, $merchantId));
        DB::table('subscription_reminder_deliveries')->where('id', $delivery->id)->update(['sent_at' => now('UTC')]);
    }
}
