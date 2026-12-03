<?php

namespace Tests\Feature;

use App\Mail\SubscriptionRenewalReminder;
use App\Models\User;
use App\Services\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SubscriptionReminderTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'billing:send-renewal-reminders';

    public function test_trial_dashboard_and_email_windows_follow_current_expiry_and_do_not_repeat(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $merchant = User::factory()->create(['approval_status' => 'approved', 'subscription_ends_at' => null]);
        $sub = app(SubscriptionManager::class)->startTrial($merchant);
        $this->actingAs($merchant)->get('/dashboard')->assertOk()->assertDontSee('Renew plan');
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertNothingSent();

        $deadline = $sub->fresh()->trial_ends_at;
        $this->travelTo($deadline->subDays(7));
        $this->get('/dashboard')->assertOk()->assertSee('Your trial ends on')->assertSee('Renew plan');
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertSent(SubscriptionRenewalReminder::class, function ($mail) use ($merchant) {
            return $mail->hasTo($merchant->email) && $mail->reminder->daysBefore === 7 && str_contains($mail->render(), route('billing.index'));
        });
        Mail::assertSentCount(1);

        $this->travelTo($deadline->subDay());
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertSentCount(2);
        $sub->update(['status' => 'active', 'ends_at' => now('UTC')->addMonth()]);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->get('/dashboard')->assertDontSee('Renew plan')->assertDontSee('Trial ends');
        Mail::assertSentCount(2);
    }

    public function test_suspended_expired_and_superseded_subscriptions_are_skipped(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
        foreach (['suspended', 'expired', 'superseded', 'disabled', 'pending', 'grace'] as $case) {
            $merchant = User::factory()->create(['approval_status' => 'approved']);
            $sub = app(SubscriptionManager::class)->startTrial($merchant);
            $sub->update(['ends_at' => now('UTC')->addHours(4), 'status' => 'active']);
            match ($case) {
                'suspended' => $sub->update(['status' => 'suspended']),
                'expired' => $sub->update(['ends_at' => now('UTC')]),
                'superseded' => $merchant->subscriptions()->create(['plan_id' => $sub->plan_id, 'ends_at' => now('UTC')->addMonth(), 'status' => 'active']),
                'disabled' => $merchant->update(['is_active' => false]),
                'pending' => $merchant->update(['approval_status' => 'pending']),
                'grace' => $sub->update(['status' => 'past_due', 'grace_ends_at' => now('UTC')->addHours(6)]),
            };
        }
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertSentCount(1);
        Mail::assertSent(SubscriptionRenewalReminder::class, fn ($mail) => $mail->reminder->period === 'grace period');
    }

    public function test_failed_mail_can_retry_and_legacy_cutoffs_use_application_timezone(): void
    {
        $merchant = User::factory()->create(['approval_status' => 'approved', 'subscription_ends_at' => now()->addHours(2)]);
        config(['mail.default' => 'log']);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->assertDatabaseCount('subscription_reminder_deliveries', 0);
        config(['mail.default' => 'unconfigured-test-transport']);
        $this->artisan(self::COMMAND)->assertFailed();
        $this->assertNull(DB::table('subscription_reminder_deliveries')->where('merchant_user_id', $merchant->id)->sole()->sent_at);
        config(['mail.default' => 'smtp']);
        Mail::fake();
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertSentCount(1);
        $this->assertNotNull(DB::table('subscription_reminder_deliveries')->where('merchant_user_id', $merchant->id)->sole()->sent_at);
    }
}
