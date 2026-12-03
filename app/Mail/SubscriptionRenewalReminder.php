<?php

namespace App\Mail;

use App\Services\Billing\RenewalReminder;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;

class SubscriptionRenewalReminder extends Mailable
{
    public function __construct(public RenewalReminder $reminder, private int $merchantId) {}

    public function headers(): Headers
    {
        $domain = parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $key = implode('.', [$this->merchantId, $this->reminder->deadline->timestamp, $this->reminder->daysBefore]);

        return new Headers(messageId: 'renewal.'.$key.'@'.$domain);
    }

    public function build(): self
    {
        return $this->subject(config('app.name').' · Subscription renewal reminder')->text('mail.subscription-renewal');
    }
}
