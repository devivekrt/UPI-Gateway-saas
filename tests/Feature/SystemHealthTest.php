<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_confirmed_admin_can_view_health_without_secrets(): void
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get('/admin/system-health')->assertRedirect(route('login'));
        $this->actingAs($merchant)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/admin/system-health')->assertForbidden();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/admin/system-health')->assertOk()
            ->assertSee('System health')
            ->assertSee('Database connection')
            ->assertDontSee((string) config('app.key'));
    }
}
