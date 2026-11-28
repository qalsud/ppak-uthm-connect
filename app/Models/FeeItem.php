<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeItem extends Model
{
    protected $fillable = [
        'name',
        'code',
        'category',
        'default_amount',
        'is_recurring',
        'is_active',
        'sort_order',
        'description',
    ];

    protected $casts = [
        'default_amount' => 'decimal:2',
        'is_recurring' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** @return HasMany<FeeItemRate, $this> */
    public function rates(): HasMany
    {
        return $this->hasMany(FeeItemRate::class);
    }

    /** @return HasMany<StudentFeeOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(StudentFeeOverride::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}
