<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

class InvoiceItem extends Model
{
    protected $guarded = ['id'];

    public function save(array $options = [])
    {
        return DB::transaction(function () use ($options) {
            if ($this->exists && $this->isDirty('invoice_id')) {
                throw new LogicException('Invoice items cannot be moved between invoices.');
            }
            $invoiceId = $this->invoice_id ?: $this->invoice?->id;
            $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            if ($invoice->issued_at !== null) {
                throw new LogicException('Issued invoice items are immutable.');
            }

            return parent::save($options);
        });
    }

    public function delete()
    {
        return DB::transaction(function () {
            $invoice = Invoice::whereKey($this->invoice_id)->lockForUpdate()->firstOrFail();
            if ($invoice->issued_at !== null) {
                throw new LogicException('Issued invoice items are immutable.');
            }

            return parent::delete();
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
