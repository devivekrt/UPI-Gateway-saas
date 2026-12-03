<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanEntitlement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    protected function setValueAttribute(mixed $value): void
    {
        // A missing limit is JSON null, not SQL NULL: the column is required
        // and MySQL validates JSON values more strictly than SQLite.
        $this->attributes['value'] = json_encode($value, JSON_THROW_ON_ERROR);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
