<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicContactTest extends TestCase
{
    use RefreshDatabase;

    private function enquiry(): array
    {
        return [
            'name' => 'Sample Merchant',
            'email' => 'merchant@example.test',
            'subject' => 'Invoice question',
            'message' => "Could you check my invoice?\nThe reference is <example>.",
        ];
    }

    public function test_policies_and_contact_are_public_and_linked_from_home_and_login(): void
    {
        foreach (['home', 'login'] as $entry) {
            $page = $this->get(route($entry))->assertOk();
            foreach (['privacy', 'terms', 'contact'] as $route) {
                $page->assertSee('href="'.route($route).'"', false);
            }
        }
        $this->get(route('privacy'))->assertOk()->assertSee('Retention and privacy requests');
        $this->get(route('terms'))->assertOk()->assertSee('Plans, billing and renewals');
        $this->get(route('contact'))->assertOk()->assertSee('Send message')->assertSee('name="_token"', false);
    }

    public function test_guest_can_send_a_message_and_confirmed_admin_can_read_it(): void
    {
        $enquiry = $this->enquiry();
        $this->post(route('contact.store'), $enquiry)->assertRedirect(route('contact'));
        $this->get(route('contact'))->assertOk()->assertSee('Your message has reached the support inbox.')
            ->assertDontSee($enquiry['message']);
        $this->get(route('contact'))->assertDontSee('Your message has reached the support inbox.');
        $this->assertDatabaseHas('contact_messages', $enquiry);
        $this->assertDatabaseCount('contact_messages', 1);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('admin.contact-messages'))->assertOk()->assertSee($enquiry['name'])
            ->assertSee($enquiry['email'])->assertSee($enquiry['subject'])->assertSee($enquiry['message'])
            ->assertDontSee('<example>', false);
    }

    public function test_inbox_requires_an_admin_and_recent_password_confirmation(): void
    {
        $inbox = route('admin.contact-messages');
        $this->get($inbox)->assertRedirect(route('login'));
        $merchant = User::factory()->create(['role' => 'merchant']);
        $this->actingAs($merchant)->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('contact').'"', false)->assertDontSee('href="'.$inbox.'"', false);
        $this->get(route('contact'))->assertOk()->assertSee($merchant->email);
        $this->withSession(['auth.password_confirmed_at' => time()])->get($inbox)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['auth.password_confirmed_at' => 0])->get($inbox)->assertRedirect(route('password.confirm'));
    }

    public function test_invalid_submission_shows_field_errors_and_saves_nothing(): void
    {
        $this->from(route('contact'))->post(route('contact.store'), [
            'name' => ['invalid'], 'email' => 'invalid', 'subject' => ' ', 'message' => str_repeat('x', 4001),
        ])->assertRedirect(route('contact'))->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
        $this->get(route('contact'))->assertOk()->assertSee('aria-invalid="true"', false);
        $this->assertDatabaseEmpty('contact_messages');
    }

    public function test_repeated_submissions_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('contact.store'), $this->enquiry())->assertRedirect(route('contact'));
        }
        $this->post(route('contact.store'), $this->enquiry())->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 5);
    }

    public function test_inbox_is_paginated_newest_first(): void
    {
        for ($i = 1; $i <= 21; $i++) {
            ContactMessage::create(['subject' => "Request #$i."] + $this->enquiry());
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('admin.contact-messages'))->assertOk()->assertSeeInOrder(['Request #21.', 'Request #2.'])
            ->assertDontSee('Request #1.');
        $this->get(route('admin.contact-messages', ['page' => 2]))->assertOk()->assertSee('Request #1.');
    }
}
