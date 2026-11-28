<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    public const KIND_CHARGE = 'charge';

    public const KIND_DISCOUNT = 'discount';

    protected $fillable = [
        'financial_record_id',
        'fee_item_id',
        'kind',
        'source',
        'description',
        'category',
        'quantity',
        'unit_amount',
        'total',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_amount' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    /** @return BelongsTo<FinancialRecord, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FinancialRecord::class, 'financial_record_id');
    }

    /** @return BelongsTo<FeeItem, $this> */
    public function feeItem(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDiscount(): bool
    {
        return $this->kind === self::KIND_DISCOUNT;
    }

    public function signedTotal(): float
    {
        $total = (float) $this->total;

        return $this->isDiscount() ? -$total : $total;
    }
}
