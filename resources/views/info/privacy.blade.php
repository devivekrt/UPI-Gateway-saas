@extends('layouts.info')
@section('title', 'Privacy Policy')
@section('intro', 'This policy explains how we use information when you run a merchant account, make a payment or contact support.')

@section('content')
    <section>
        <h2>Who handles your information</h2>
        <p>This policy covers the {{ config('app.name') }} service operated by {{ \App\Models\BillingSetting::whereKey(1)->value('legal_name') ?: 'the operator of this site' }}. A merchant who sells you goods or services also uses your information to fulfil your order. You can contact that merchant using the details on your order or receipt.</p>
    </section>
    <section>
        <h2>What we collect and why</h2>
        <ul>
            <li><strong>Merchant accounts.</strong> We use your name, business details, email, and any phone number you provide to manage your account. We use your UPI account details and configured provider credentials to create payment requests and check their status.</li>
            <li><strong>Orders and billing.</strong> We record amounts, order references, payment status, transaction references and any customer details supplied with the order. We use them to match payments and resolve discrepancies. For subscriptions we also use invoice details and any payment evidence you submit for review.</li>
            <li><strong>Support.</strong> When you contact us, we store your name, email, subject and message in the administrator inbox so the team can review your request and reach you.</li>
        </ul>
    </section>
    <section>
        <h2>Cookies, logs and service providers</h2>
        <p>We use session and security cookies to keep you signed in and protect forms. Technical logs help investigate errors and unusual activity. Public pages request fonts from Google Fonts, which receives connection information such as your IP address.</p>
        <p>Payment details are shared with the provider configured for the transaction. Merchants can receive order updates through their dashboard and configured webhook. Hosting and email providers may process data to run the service and deliver account or billing messages.</p>
    </section>
    <section>
        <h2>Retention and privacy requests</h2>
        <p>The operator keeps records for account administration, payment reconciliation, support and applicable recordkeeping obligations. Some invoice and transaction records may need to be kept after an account closes.</p>
        <p>To ask what information we hold, request a correction or deletion, withdraw consent where applicable, or raise a privacy concern, use the <a href="{{ route('contact') }}">Contact Us form</a>. Tell us which account or order your request concerns. We may ask you to verify your identity before releasing or changing a record.</p>
    </section>
@endsection
