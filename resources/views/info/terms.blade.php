@extends('layouts.info')
@section('title', 'Terms and Conditions')
@section('intro', 'These terms cover merchant accounts, subscription billing and the use of payment links on this site.')

@section('content')
    <section>
        <h2>Using the service</h2>
        <p>{{ \App\Models\BillingSetting::whereKey(1)->value('legal_name') ?: 'The operator of this site' }} provides {{ config('app.name') }} for merchants to create payment links, track orders and receive payment updates. By using the service, you agree to these terms.</p>
        <p>Use accounts and payment details you are authorised to manage. Keep your sign-in details, API credentials and webhook signing secrets private. Contact support if you suspect someone else has access.</p>
    </section>
    <section>
        <h2>Payments and orders</h2>
        <p>Customer payments go to the receiving account the merchant configures. Check the payee name and amount in your payment app before authorising a transfer. A submitted UTR is a reference for review. Merchants should fulfil an order once the payment has been confirmed.</p>
        <p>The merchant handles delivery, cancellations and refunds for the goods or services they sell. For a debit or failed transfer, you can also contact your UPI app or bank with the transaction reference.</p>
    </section>
    <section>
        <h2>Plans, billing and renewals</h2>
        <p>Review the price, billing period and limits shown for your plan before paying. Your invoice identifies the platform subscription charge. Where manual UTR review is used, the payment must be verified before paid access starts or renews.</p>
        <p>For a duplicate charge, cancellation request or other subscription billing issue, send support your invoice number so the team can review that charge.</p>
    </section>
    <section>
        <h2>Acceptable use</h2>
        <p>Use the service for lawful transactions. Fraudulent orders, false payment confirmations, unauthorised use of another merchant’s account and attempts to bypass provider limits are prohibited. Access may be restricted to investigate misuse or protect affected accounts.</p>
    </section>
    <section>
        <h2>Questions about these terms</h2>
        <p>Reach the operator through the <a href="{{ route('contact') }}">Contact Us form</a>. Our <a href="{{ route('privacy') }}">Privacy Policy</a> explains how we handle account, payment and support information.</p>
    </section>
@endsection
