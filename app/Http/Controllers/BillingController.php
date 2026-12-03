<?php

namespace App\Http\Controllers;

use App\Models\BillingPayment;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Billing\BillingMoney;
use App\Services\Billing\BillingPaymentService;
use App\Services\Billing\InvoicePdf;
use App\Services\Billing\SubscriptionCheckout;
use App\Services\MerchantEntitlements;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function index(Request $request, SubscriptionCheckout $checkout, MerchantEntitlements $entitlements)
    {
        $merchant = $request->user();

        return view('billing.index', [
            'invoices' => $merchant->invoices()->latest('id')->paginate(20),
            'plans' => Plan::catalogue()->get(),
            'receiver' => $checkout->receivingAccount(),
            'subscription' => $entitlements->subscription($merchant),
            'accessStatus' => $entitlements->status($merchant),
            'notices' => DB::table('merchant_notifications')->where('merchant_user_id', $merchant->id)
                ->latest('id')->limit(10)->get(),
        ]);
    }

    public function requestInvoice(Request $request, SubscriptionCheckout $checkout)
    {
        $data = $request->validate(['plan_id' => ['required', 'exists:plans,id'], 'interval' => ['required', Rule::in(['monthly', 'yearly'])]]);
        $price = PlanPrice::where('plan_id', $data['plan_id'])->where('interval', $data['interval'])->where('is_current', true)->firstOrFail();

        return $this->checkoutResponse($checkout->start($request->user(), $price));
    }

    public function checkout(Request $request, Invoice $invoice, SubscriptionCheckout $checkout)
    {
        return $this->checkoutResponse($checkout->start($request->user(), $invoice));
    }

    private function checkoutResponse(Invoice|Order $result)
    {
        return $result instanceof Order ? redirect()->to($result->paymentUrl()) : redirect()->route('billing.show', $result);
    }

    public function show(Request $request, Invoice $invoice, SubscriptionCheckout $checkout)
    {
        $this->owner($request, $invoice);
        $lastCheckout = $invoice->checkoutOrders()->latest('id')->first();
        $receiver = $checkout->receivingAccount();
        $payee = $invoice->manual_upi_payee;
        $upiLink = $qrImage = null;
        if ($payee && in_array($invoice->displayStatus(), ['unpaid', 'overdue'], true)
            && $receiver?->provider === 'manual' && $receiver->id === $invoice->manual_upi_account_id
            && $receiver->upi_id === $payee['upi_id']) {
            $upiLink = 'upi://pay?'.http_build_query([
                'pa' => $payee['upi_id'], 'pn' => $payee['name'], 'cu' => 'INR',
                'am' => BillingMoney::display($invoice->total_minor), 'tn' => $invoice->number,
            ], '', '&', PHP_QUERY_RFC3986);
            $writer = new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd));
            $qrImage = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($upiLink));
        }
        $pendingCheckout = $lastCheckout?->isPending() && $lastCheckout->expires_at?->isFuture();

        return view('billing.show', [
            'invoice' => $invoice->load('items', 'payments.verifications', 'plan'),
            'lastCheckout' => $lastCheckout,
            'receiver' => $receiver,
            'upiLink' => $upiLink,
            'qrImage' => $qrImage,
            'checkoutAvailable' => $pendingCheckout ? $checkout->canCollect($lastCheckout)
                : ($receiver && ($receiver->provider !== 'manual' || ! $lastCheckout)),
        ]);
    }

    public function pdf(Request $request, Invoice $invoice, InvoicePdf $pdf)
    {
        $this->owner($request, $invoice);

        return response($pdf->render($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function submit(Request $request, Invoice $invoice, BillingPaymentService $service)
    {
        $this->owner($request, $invoice);
        $data = $request->validate(['reference' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{6,80}$/'], 'paid_at' => ['required', 'date', 'before_or_equal:now'], 'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);
        $paidAt = $invoice->manual_upi_payee
            ? CarbonImmutable::parse($data['paid_at'], config('app.timezone'))->utc()->toDateTimeString()
            : $data['paid_at'];
        $service->submit($request->user(), $invoice, $data['reference'], $paidAt, $request->file('receipt'));

        return back()->with('status', 'Payment report submitted for administrator verification. Access has not changed.');
    }

    public function cancel(Request $request, BillingPayment $payment, BillingPaymentService $service)
    {
        abort_unless($payment->merchant_user_id === $request->user()->id, 404);
        $service->cancel($request->user(), $payment);

        return back()->with('status', 'Pending payment report cancelled.');
    }

    public function receipt(Request $request, BillingPayment $payment)
    {
        abort_unless($payment->merchant_user_id === $request->user()->id, 404);
        abort_unless($payment->receipt_path && Storage::disk('local')->exists($payment->receipt_path), 404);

        return Storage::disk('local')->download($payment->receipt_path, 'receipt-'.$payment->id.'.'.pathinfo($payment->receipt_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }

    private function owner(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->merchant_user_id === $request->user()->id, 404);
    }
}
