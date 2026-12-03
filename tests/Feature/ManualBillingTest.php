<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\BillingPayment;
use App\Models\BillingSetting;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\CreditNoteService;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\ManualBillingProvider;
use App\Services\Billing\PaymentVerificationService;
use App\Services\MerchantEntitlements;
use App\Services\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class ManualBillingTest extends TestCase
{
    use RefreshDatabase;

    private function merchant(): User
    {
        $merchant = User::factory()->create(['role' => 'merchant', 'approval_status' => 'approved']);
        app(SubscriptionManager::class)->startTrial($merchant);

        return $merchant;
    }

    private function price(string $interval = 'monthly'): PlanPrice
    {
        $price = Plan::where('slug', 'full')->firstOrFail()->prices()->where('interval', $interval)->where('is_current', true)->firstOrFail();
        $price->update(['amount_minor' => $interval === 'monthly' ? 10000 : 100000]);

        return $price;
    }

    private function invoice(User $merchant, string $interval = 'monthly'): Invoice
    {
        BillingSetting::findOrFail(1)->update(['legal_name' => 'Example Seller', 'legal_address' => '10 Example Street, Mumbai', 'contact_email' => 'billing@example.test', 'payment_instructions' => 'Transfer to platform bank account shown on statement']);

        return app(BillingService::class)->requestInvoice($merchant, $this->price($interval));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function report(User $merchant, Invoice $invoice, string $reference = 'BANKREF123'): BillingPayment
    {
        $this->actingAs($merchant)->post(route('billing.payments.submit', $invoice), ['reference' => $reference, 'paid_at' => now('UTC')->subMinute()->format('Y-m-d H:i:s')])->assertRedirect();

        return $invoice->payments()->latest('id')->firstOrFail();
    }

    private function approve(BillingPayment $payment, User $admin): void
    {
        app(PaymentVerificationService::class)->approve($payment, $admin, $this->bankEvidence($payment->reference_normalized, '100.00'), '127.0.0.1');
    }

    private function bankEvidence(string $reference, string $amount): array
    {
        return ['bank_reference' => $reference, 'amount' => $amount, 'paid_at' => now('UTC')->format('Y-m-d H:i:s'), 'receiving_account' => 'Bank ending 1234', 'bank_record_locator' => 'Statement row 2026-001', 'reason' => 'Matched independent platform bank statement', 'evidence_source' => 'bank_statement', 'bank_record_checked' => true, 'reference_checked' => true, 'amount_checked' => true, 'date_checked' => true, 'receiving_account_checked' => true];
    }

    private function refundEvidence(string $reference, string $amount): array
    {
        return ['reference' => $reference, 'amount' => $amount, 'date' => now('UTC')->format('Y-m-d H:i:s'), 'record_locator' => 'Refund statement row 001', 'reason' => 'Matched independent refund statement', 'source' => 'bank_or_provider_record', 'record_checked' => true, 'reference_checked' => true, 'amount_checked' => true, 'date_checked' => true];
    }

    public function test_monthly_and_yearly_invoices_use_paise_and_tax_snapshot(): void
    {
        $merchant = $this->merchant();
        BillingSetting::findOrFail(1)->update(['tax_mode' => 'intra', 'cgst_bps' => 900, 'sgst_bps' => 900, 'legal_name' => 'Example Platform', 'gstin' => '12ABCDE1234F1Z5']);
        $monthly = $this->invoice($merchant);
        $yearly = $this->invoice($merchant, 'yearly');
        $this->assertSame(10000, (int) $monthly->subtotal_minor);
        $this->assertSame(1800, (int) $monthly->tax_minor);
        $this->assertSame(11800, (int) $monthly->total_minor);
        $this->assertSame(['cgst' => 900, 'sgst' => 900], $monthly->tax_breakdown);
        $this->assertSame(118000, (int) $yearly->total_minor);
        $this->assertNotSame($monthly->number, $yearly->number);
        $this->assertSame(1, $monthly->items()->count());
        BillingSetting::findOrFail(1)->update(['tax_mode' => 'none']);
        $this->assertSame(11800, (int) $monthly->fresh()->total_minor);
        $this->assertStringStartsWith('%PDF-1.4', app(InvoicePdf::class)->render($monthly));
    }

    public function test_issued_invoice_amount_and_items_are_immutable(): void
    {
        $invoice = $this->invoice($this->merchant());
        $this->expectException(LogicException::class);
        $invoice->update(['total_minor' => 1]);
    }

    public function test_issued_items_reject_create_update_delete_and_preserve_totals(): void
    {
        $invoice = $this->invoice($this->merchant());
        $item = $invoice->items()->firstOrFail();
        $original = [$invoice->total_minor, $invoice->seller_snapshot, $invoice->tax_breakdown, $item->total_minor];
        foreach ([
            fn () => $invoice->items()->create(['description' => 'Late charge', 'quantity' => 1, 'unit_amount_minor' => 1, 'subtotal_minor' => 1, 'tax_minor' => 0, 'total_minor' => 1]),
            fn () => $item->update(['total_minor' => 1]),
            fn () => $item->delete(),
            fn () => $invoice->update(['total_minor' => 1]),
        ] as $change) {
            try {
                $change();
                $this->fail('Issued invoice mutation succeeded.');
            } catch (LogicException $expected) {
                $this->assertNotEmpty($expected->getMessage());
            }
        }
        $this->assertSame(1, $invoice->items()->count());
        $this->assertSame($original[0], $invoice->fresh()->total_minor);
        $this->assertEquals($original[1], $invoice->fresh()->seller_snapshot);
        $this->assertEquals($original[2], $invoice->fresh()->tax_breakdown);
        $this->assertSame($original[3], $item->fresh()->total_minor);
    }

    public function test_draft_cannot_be_issued_with_mismatched_item_totals(): void
    {
        $issued = $this->invoice($this->merchant());
        $draft = $issued->replicate();
        $draft->number = null;
        $draft->issued_at = null;
        $draft->status = 'draft';
        $draft->save();
        $draft->items()->create(['description' => 'Incomplete draft', 'quantity' => 1, 'unit_amount_minor' => 1, 'subtotal_minor' => 1, 'tax_minor' => 0, 'total_minor' => 1]);
        $this->expectException(LogicException::class);
        $draft->update(['issued_at' => now('UTC'), 'status' => 'unpaid']);
    }

    public function test_draft_invoice_items_can_be_edited_before_issue(): void
    {
        $issued = $this->invoice($this->merchant());
        $draft = $issued->replicate();
        $draft->number = null;
        $draft->issued_at = null;
        $draft->status = 'draft';
        $draft->save();
        $item = $draft->items()->create(['description' => 'Draft', 'quantity' => 1, 'unit_amount_minor' => 100, 'subtotal_minor' => 100, 'tax_minor' => 0, 'total_minor' => 100]);
        $item->update(['description' => 'Edited draft']);
        $this->assertSame('Edited draft', $item->fresh()->description);
        $item->delete();
        $this->assertSame(0, $draft->items()->count());
    }

    public function test_payment_report_never_activates_and_duplicate_reference_is_blocked(): void
    {
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $payment = $this->report($merchant, $invoice);
        $this->assertSame('pending_verification', $invoice->fresh()->status);
        $this->assertSame('trialing', app(MerchantEntitlements::class)->status($merchant));
        $other = $this->merchant();
        $otherInvoice = $this->invoice($other);
        $this->actingAs($other)->post(route('billing.payments.submit', $otherInvoice), ['reference' => $payment->reference, 'paid_at' => now('UTC')->format('Y-m-d H:i:s')])->assertSessionHasErrors('reference');
        $this->actingAs($merchant)->post(route('billing.payments.submit', $invoice), ['reference' => 'BANKREF999', 'paid_at' => now('UTC')->format('Y-m-d H:i:s')])->assertSessionHasErrors('invoice');
    }

    public function test_rejection_does_not_activate_and_allows_new_reference(): void
    {
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $payment = $this->report($merchant, $invoice);
        $admin = $this->admin();
        app(PaymentVerificationService::class)->reject($payment, $admin, 'Bank record not found', '127.0.0.1');
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('trialing', app(MerchantEntitlements::class)->status($merchant));
        $this->report($merchant, $invoice, 'BANKREF999');
        $this->assertDatabaseHas('billing_payment_verifications', ['billing_payment_id' => $payment->id, 'decision' => 'rejected']);
    }

    public function test_admin_approval_renews_once_and_audits(): void
    {
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $payment = $this->report($merchant, $invoice);
        $admin = $this->admin();
        $before = $merchant->subscriptions()->firstOrFail()->ends_at;
        $this->approve($payment, $admin);
        $after = $merchant->subscriptions()->firstOrFail()->fresh()->ends_at;
        $this->assertTrue($after->greaterThan($before));
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->approve($payment, $admin);
        $this->assertTrue($after->equalTo($merchant->subscriptions()->firstOrFail()->fresh()->ends_at));
        $this->assertDatabaseCount('billing_payment_verifications', 1);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'billing_payment_approved', 'subject_id' => $payment->id]);
        $this->assertDatabaseHas('subscription_events', ['event_type' => 'manual_payment_verified']);
        $this->assertDatabaseHas('merchant_notifications', ['type' => 'billing_payment_approved', 'merchant_user_id' => $merchant->id]);
    }

    public function test_active_renewal_extends_paid_through_and_expired_starts_now(): void
    {
        $merchant = $this->merchant();
        $admin = $this->admin();
        $this->approve($this->report($merchant, $this->invoice($merchant)), $admin);
        $paidThrough = $merchant->subscriptions()->firstOrFail()->fresh()->ends_at;
        $secondPrice = $this->price('yearly');
        $second = app(BillingService::class)->requestInvoice($merchant, $secondPrice);
        $payment = $this->report($merchant, $second, 'SECONDREF123');
        app(PaymentVerificationService::class)->approve($payment, $admin, $this->bankEvidence('SECONDREF123', '1000.00'), '127.0.0.1');
        $this->assertTrue($merchant->subscriptions()->firstOrFail()->fresh()->ends_at->greaterThan($paidThrough->addMonths(11)));
        $this->travel(14)->months();
        $third = $this->invoice($merchant);
        $thirdPayment = $this->report($merchant, $third, 'THIRDREF123');
        $this->approve($thirdPayment, $admin);
        $actual = $merchant->subscriptions()->firstOrFail()->fresh()->ends_at;
        $this->assertTrue($actual->between(now('UTC')->addMonth()->subMinute(), now('UTC')->addMonth()->addMinute()), 'Actual '.$actual.' expected near '.now('UTC')->addMonth());
    }

    public function test_merchant_isolation_for_invoice_pdf_and_receipt(): void
    {
        Storage::fake('local');
        $a = $this->merchant();
        $b = $this->merchant();
        $invoice = $this->invoice($a);
        $this->actingAs($a)->post(route('billing.payments.submit', $invoice), ['reference' => 'RECEIPT123', 'paid_at' => now('UTC')->format('Y-m-d H:i:s'), 'receipt' => UploadedFile::fake()->image('proof.png')])->assertRedirect();
        $payment = $invoice->payments()->firstOrFail();
        $this->assertNotNull($payment->receipt_path);
        $this->actingAs($b)->get(route('billing.show', $invoice))->assertNotFound();
        $this->get(route('billing.pdf', $invoice))->assertNotFound();
        $this->get(route('billing.payments.receipt', $payment))->assertNotFound();
        $this->actingAs($a)->get(route('billing.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('billing.payments.receipt', $payment))->assertOk();
    }

    public function test_non_admin_cannot_approve_and_credit_note_tracks_refund(): void
    {
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $payment = $this->report($merchant, $invoice);
        $this->actingAs($merchant)->post(route('admin.billing.payments.approve', $payment), ['bank_reference' => $payment->reference, 'amount' => '100.00', 'paid_at' => now('UTC')->format('Y-m-d H:i:s'), 'reason' => 'Matched platform bank record', 'bank_record_checked' => 1])->assertForbidden();
        $admin = $this->admin();
        $this->approve($payment, $admin);
        $note = app(CreditNoteService::class)->issue($invoice, $admin, '100.00', 'REFUNDREF123', 'External bank refund recorded', '127.0.0.1');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('unverified', $note->fresh()->refund_status);
        app(CreditNoteService::class)->verifyRefund($note, $admin, $this->refundEvidence('REFUNDREF123', '100.00'), '127.0.0.1');
        $this->assertSame('refunded', $invoice->fresh()->status);
        $this->assertSame(10000, (int) $note->amount_minor);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'billing_credit_note_issued', 'subject_id' => $note->id]);
    }

    public function test_invalid_reference_and_duplicate_receipt_submission_are_rejected(): void
    {
        Storage::fake('local');
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $this->actingAs($merchant)->post(route('billing.payments.submit', $invoice), ['reference' => 'bad!', 'paid_at' => now('UTC')->format('Y-m-d H:i:s')])->assertSessionHasErrors('reference');
        $this->post(route('billing.payments.submit', $invoice), ['reference' => 'VALIDREF123', 'paid_at' => now('UTC')->format('Y-m-d H:i:s'), 'receipt' => UploadedFile::fake()->image('receipt.png')])->assertRedirect();
        $this->post(route('billing.payments.submit', $invoice), ['reference' => 'OTHERREF123', 'paid_at' => now('UTC')->format('Y-m-d H:i:s'), 'receipt' => UploadedFile::fake()->image('other.png')])->assertSessionHasErrors('invoice');
        $this->assertDatabaseCount('billing_payments', 1);
        $this->assertSame('trialing', app(MerchantEntitlements::class)->status($merchant));
    }

    public function test_admin_bank_mismatch_cannot_activate_subscription(): void
    {
        $merchant = $this->merchant();
        $payment = $this->report($merchant, $this->invoice($merchant));
        $admin = $this->admin();
        try {
            app(PaymentVerificationService::class)->approve($payment, $admin, $this->bankEvidence('OTHERBANKREF', '100.00'), '127.0.0.1');
            $this->fail('Expected bank reference rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bank_reference', $e->errors());
        }
        try {
            app(PaymentVerificationService::class)->approve($payment, $admin, $this->bankEvidence($payment->reference_normalized, '99.99'), '127.0.0.1');
            $this->fail('Expected amount rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertSame('pending_verification', $payment->fresh()->status);
        $this->assertSame('trialing', app(MerchantEntitlements::class)->status($merchant));
    }

    public function test_interstate_tax_and_credit_note_cap(): void
    {
        BillingSetting::findOrFail(1)->update(['tax_mode' => 'inter', 'igst_bps' => 1800, 'legal_name' => 'Example Platform', 'gstin' => '12ABCDE1234F1Z5']);
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $this->assertSame(['igst' => 1800], $invoice->tax_breakdown);
        $admin = $this->admin();
        $payment = $this->report($merchant, $invoice, 'TAXREF123');
        app(PaymentVerificationService::class)->approve($payment, $admin, $this->bankEvidence('TAXREF123', '118.00'), '127.0.0.1');
        $service = app(CreditNoteService::class);
        $service->issue($invoice, $admin, '50.00', 'REFUNDTEST123', 'Partial external refund confirmed', '127.0.0.1');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->expectException(ValidationException::class);
        $service->issue($invoice, $admin, '70.00', 'REFUNDTEST456', 'Would exceed invoice total', '127.0.0.1');
    }

    public function test_paid_invoice_requires_seller_details_and_payment_instructions(): void
    {
        $merchant = $this->merchant();
        $price = $this->price();
        try {
            app(BillingService::class)->requestInvoice($merchant, $price);
            $this->fail('Invoice issued without seller details');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('billing', $e->errors());
        }
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_invoice_snapshot_and_pdf_keep_original_seller_content(): void
    {
        $invoice = $this->invoice($this->merchant());
        BillingSetting::findOrFail(1)->update(['legal_name' => 'Changed Seller', 'legal_address' => 'Changed address', 'contact_email' => 'changed@example.test', 'payment_instructions' => 'Changed bank']);
        $snapshot = $invoice->fresh()->seller_snapshot;
        $this->assertSame('Example Seller', $snapshot['legal_name']);
        $this->assertSame('billing@example.test', $snapshot['contact_email']);
        $pdf = app(InvoicePdf::class)->render($invoice->fresh());
        $this->assertStringContainsString('Example Seller', $pdf);
        $this->assertStringContainsString('10 Example Street', $pdf);
        $this->assertStringContainsString('billing@example.test', $pdf);
        $this->assertStringContainsString('Transfer to platform bank account', $pdf);
        $this->assertStringNotContainsString('Changed Seller', $pdf);
        $this->assertSame('Transfer to platform bank account shown on statement', app(ManualBillingProvider::class)->createPaymentRequest($invoice->fresh())['instructions']);
        $this->actingAs($invoice->merchant)->get(route('billing.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_incomplete_bank_evidence_cannot_activate(): void
    {
        $merchant = $this->merchant();
        $payment = $this->report($merchant, $this->invoice($merchant));
        $admin = $this->admin();
        $evidence = $this->bankEvidence($payment->reference_normalized, '100.00');
        unset($evidence['receiving_account']);
        try {
            app(PaymentVerificationService::class)->approve($payment, $admin, $evidence, '127.0.0.1');
            $this->fail('Accepted incomplete bank evidence');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('receiving_account', $e->errors());
        }
        $this->assertSame('pending_verification', $payment->fresh()->status);
        $this->assertDatabaseCount('billing_payment_verifications', 0);
    }

    public function test_long_payment_instructions_keep_total_on_a_second_pdf_page(): void
    {
        $merchant = $this->merchant();
        BillingSetting::findOrFail(1)->update(['legal_name' => 'Example Seller', 'legal_address' => '10 Example Street', 'contact_email' => 'billing@example.test', 'payment_instructions' => str_repeat('Statement payment instruction segment. ', 90)]);
        $invoice = app(BillingService::class)->requestInvoice($merchant, $this->price());
        $pdf = app(InvoicePdf::class)->render($invoice);
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertStringContainsString('TOTAL INR: 100.00', $pdf);
    }

    public function test_refund_is_unverified_until_independent_record_matches(): void
    {
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $admin = $this->admin();
        $this->approve($this->report($merchant, $invoice), $admin);
        $note = app(CreditNoteService::class)->issue($invoice, $admin, '100.00', 'REFUNDREF123', 'Credit note requested by admin', '127.0.0.1');
        $this->assertSame('unverified', $note->fresh()->refund_status);
        $this->assertSame('paid', $invoice->fresh()->status);
        $bad = $this->refundEvidence('REFUNDREF123', '100.00');
        unset($bad['record_locator']);
        try {
            app(CreditNoteService::class)->verifyRefund($note, $admin, $bad, '127.0.0.1');
            $this->fail('Accepted incomplete refund evidence');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('record_locator', $e->errors());
        }
        $bad = $this->refundEvidence('REFUNDREF123', '99.99');
        $this->expectException(ValidationException::class);
        app(CreditNoteService::class)->verifyRefund($note, $admin, $bad, '127.0.0.1');
    }

    public function test_refund_verification_is_idempotent_and_preserves_credit_note(): void
    {
        $merchant = $this->merchant();
        $invoice = $this->invoice($merchant);
        $admin = $this->admin();
        $this->approve($this->report($merchant, $invoice), $admin);
        $note = app(CreditNoteService::class)->issue($invoice, $admin, '100.00', 'REFUNDREF123', 'Credit note requested by admin', '127.0.0.1');
        $evidence = $this->refundEvidence('REFUNDREF123', '100.00');
        $service = app(CreditNoteService::class);
        $service->verifyRefund($note, $admin, $evidence, '127.0.0.1');
        $service->verifyRefund($note, $admin, $evidence, '127.0.0.1');
        $this->assertSame('verified', $note->fresh()->refund_status);
        $this->assertSame('refunded', $invoice->fresh()->status);
        $this->assertDatabaseCount('credit_notes', 1);
        $this->assertSame(1, AdminAuditLog::where('action', 'billing_refund_verified')->count());
    }

    public function test_migration_rollback_refuses_to_delete_financial_records(): void
    {
        $invoice = $this->invoice($this->merchant());
        $hardening = require database_path('migrations/2026_11_24_000001_harden_manual_billing_records.php');
        try {
            $hardening->down();
            $this->fail('Hardening rollback removed seller/verification fields');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Financial verification history exists', $e->getMessage());
        }
        $phase2 = require database_path('migrations/2026_11_23_000001_create_manual_billing_tables.php');
        try {
            $phase2->down();
            $this->fail('Billing rollback removed financial records');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Billing records exist', $e->getMessage());
        }
        $phase1 = require database_path('migrations/2026_11_22_000001_create_saas_subscription_tables.php');
        try {
            $phase1->down();
            $this->fail('Subscription rollback removed records');
        } catch (LogicException $e) {
            $this->assertStringContainsString('SaaS or financial records exist', $e->getMessage());
        }
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }
}
