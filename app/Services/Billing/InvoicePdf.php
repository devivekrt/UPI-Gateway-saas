<?php

namespace App\Services\Billing;

use App\Models\Invoice;

class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('items', 'plan');
        $seller = $invoice->seller_snapshot;
        $buyer = $invoice->buyer_snapshot;
        $lines = [
            'SUBSCRIPTION INVOICE / PAYMENT RECORD',
            'Invoice: '.$invoice->number,
            'Status: '.strtoupper($invoice->status),
            'Issued: '.$invoice->issued_at?->format('Y-m-d H:i').' UTC',
            'Due: '.$invoice->due_at?->format('Y-m-d H:i').' UTC',
            'Seller: '.($seller['legal_name'] ?? 'Not recorded'),
            'Seller address: '.($seller['legal_address'] ?? 'Not recorded'),
            'Seller contact: '.($seller['contact_email'] ?? 'Not recorded').(empty($seller['contact_phone']) ? '' : ' / '.$seller['contact_phone']),
            'Buyer: '.($buyer['business_name'] ?: $buyer['name']),
            'Buyer contact: '.$buyer['email'],
            'Plan: '.($invoice->items->first()?->description ?? 'Subscription').' / '.$invoice->billing_interval,
            'Subtotal INR: '.BillingMoney::display((int) $invoice->subtotal_minor),
        ];
        if (! empty($seller['gstin'])) {
            $lines[] = 'Seller GSTIN: '.$seller['gstin'];
        }
        $lines[] = 'Tax mode: '.($seller['tax_mode'] ?? 'not recorded');
        if ($payee = $invoice->manual_upi_payee) {
            $lines[] = 'Manual UPI recipient: '.$payee['name'].' / '.$payee['upi_id'];
            $lines[] = 'Payment instructions: Open the invoice in Billing to pay or submit your bank UTR.';
        } else {
            $lines[] = 'Payment instructions: '.($seller['payment_instructions'] ?? 'Not recorded');
        }
        foreach ($invoice->tax_breakdown as $key => $amount) {
            $lines[] = strtoupper($key).' INR: '.BillingMoney::display((int) $amount);
        }
        $lines[] = 'TOTAL INR: '.BillingMoney::display((int) $invoice->total_minor);
        $lines[] = 'GST treatment and invoice details require accountant review.';
        $rows = [];
        foreach ($lines as $line) {
            $ascii = preg_replace('/\s+/', ' ', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $line) ?: $line);
            foreach (str_split($ascii, 85) as $segment) {
                $rows[] = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $segment);
            }
        }
        $pages = array_chunk($rows, 42);
        $pageIds = [];
        foreach ($pages as $index => $unused) {
            $pageIds[] = 4 + $index * 2;
        }
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.implode(' ', array_map(fn ($id) => $id.' 0 R', $pageIds)).'] /Count '.count($pages).' >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        foreach ($pages as $index => $pageRows) {
            $pageId = $pageIds[$index];
            $contentId = $pageId + 1;
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $content = 'BT /F1 11 Tf 50 790 Td 17 TL ';
            foreach ($pageRows as $row) {
                $content .= '('.$row.") Tj T*\n";
            }
            $content .= 'ET';
            $objects[] = '<< /Length '.strlen($content).' >>'."\nstream\n".$content."\nendstream";
        }
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $size = count($objects) + 1;
        $xref = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
