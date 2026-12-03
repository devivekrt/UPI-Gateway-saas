<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_can_reset_password_with_one_time_email_token(): void
    {
        Notification::fake();
        $merchant = User::factory()->create(['password' => 'old-password-123']);
        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), ['email' => $merchant->email])
            ->assertRedirect()->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($merchant, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);
        $this->get(route('password.reset', ['token' => $token, 'email' => $merchant->email]))
            ->assertOk()->assertSee('Choose a new password');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $merchant->email,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password-456', $merchant->fresh()->password));
        $this->assertFalse(Hash::check('old-password-123', $merchant->fresh()->password));
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $merchant->email,
            'password' => 'another-password-789',
            'password_confirmation' => 'another-password-789',
        ])->assertSessionHasErrors('email');
    }

    public function test_unknown_email_gets_same_reset_request_response(): void
    {
        Notification::fake();
        $known = User::factory()->create();
        $knownResponse = $this->post(route('password.email'), ['email' => $known->email]);
        $knownStatus = session('status');
        $unknownResponse = $this->post(route('password.email'), ['email' => 'unknown@example.test']);

        $knownResponse->assertRedirect()->assertSessionHas('status');
        $unknownResponse->assertRedirect()->assertSessionHas('status');
        $this->assertSame($knownStatus, session('status'));
    }
}
