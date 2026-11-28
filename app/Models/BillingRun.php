<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingRun extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'billing_year',
        'billing_month',
        'due_on',
        'centre_id',
        'class',
        'status',
        'created_by',
        'published_at',
        'notes',
    ];

    protected $casts = [
        'billing_year' => 'integer',
        'billing_month' => 'integer',
        'due_on' => 'date:Y-m-d',
        'published_at' => 'datetime',
    ];

    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    /** @return HasMany<FinancialRecord, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(FinancialRecord::class, 'billing_run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }
}
