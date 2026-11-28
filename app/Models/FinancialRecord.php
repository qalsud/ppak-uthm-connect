<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCentreThroughStudent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class FinancialRecord extends Model
{
    use BelongsToCentreThroughStudent, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_VOID = 'void';

    protected $fillable = [
        'student_id',
        'billing_year',
        'billing_month',
        'invoice_no',
        'billing_run_id',
        'month',
        'due_on',
        'issued_at',
        'voided_at',
        'notes',
        'amount',
        'subtotal',
        'discount_total',
        'amount_paid',
        'overtime_hours',
        'status',
        'paid_on',
        'stripe_session_id',
        'ReceiptGenerated',
    ];

    protected $casts = [
        'billing_year' => 'integer',
        'billing_month' => 'integer',
        'amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'overtime_hours' => 'decimal:2',
        'due_on' => 'date:Y-m-d',
        'issued_at' => 'datetime',
        'voided_at' => 'datetime',
        'paid_on' => 'date:Y-m-d',
        'ReceiptGenerated' => 'boolean',
    ];

    protected $appends = ['balance'];

    protected static function booted(): void
    {
        static::creating(function (self $record): void {
            $due = $record->due_on;

            if ($record->billing_year === null) {
                $record->billing_year = $due ? $due->year : now()->year;
            }

            if ($record->billing_month === null) {
                $record->billing_month = $record->month
                    ? (int) Carbon::parse('1 '.$record->month)->month
                    : ($due ? $due->month : now()->month);
            }

            if (! $record->month) {
                $record->month = Carbon::create(null, (int) $record->billing_month, 1)->format('F');
            }

            $record->status ??= self::STATUS_UNPAID;
            $record->amount ??= 0;
            $record->subtotal ??= 0;
            $record->discount_total ??= 0;
            $record->amount_paid ??= 0;

            if ((float) $record->subtotal <= 0 && (float) $record->amount > 0) {
                $record->subtotal = $record->amount;
            }

            if ($record->status === self::STATUS_PAID && (float) $record->amount_paid <= 0) {
                $record->amount_paid = $record->amount;
            }

            $record->issued_at ??= $record->status === self::STATUS_DRAFT ? null : now();
        });

        static::created(function (self $record): void {
            if (! $record->invoice_no) {
                $record->forceFill([
                    'invoice_no' => config('finance.invoice_prefix', 'INV').'-'.$record->billing_year.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
                ])->saveQuietly();
            }
        });
    }

    public function isOverdue(): bool
    {
        return $this->balance > 0
            && $this->due_on !== null
            && $this->due_on->isPast();
    }

    public function getBalanceAttribute(): float
    {
        return max(0, round((float) $this->amount - (float) $this->amount_paid, 2));
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** @return BelongsTo<BillingRun, $this> */
    public function billingRun(): BelongsTo
    {
        return $this->belongsTo(BillingRun::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function isPartial(): bool
    {
        return $this->status === self::STATUS_PARTIAL;
    }

    public function isOutstanding(): bool
    {
        return in_array($this->status, [self::STATUS_UNPAID, self::STATUS_PARTIAL], true);
    }

    public function scopeOutstanding($query)
    {
        return $query->whereIn('status', [self::STATUS_UNPAID, self::STATUS_PARTIAL]);
    }

    public function scopeIssued($query)
    {
        return $query->whereNotIn('status', [self::STATUS_DRAFT, self::STATUS_VOID]);
    }

    public function scopeForPeriod($query, int $year, int $month)
    {
        return $query->where('billing_year', $year)->where('billing_month', $month);
    }
}
