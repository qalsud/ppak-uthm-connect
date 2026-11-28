<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCentreThroughStudent;
use App\Support\ActiveCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Payment extends Model
{
    use BelongsToCentreThroughStudent;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    protected $fillable = [
        'payment_no',
        'user_id',
        'student_id',
        'amount',
        'method',
        'reference',
        'received_by',
        'notes',
        'financial_record_ids',
        'stripe_session_id',
        'refund_id',
        'refunded_amount',
        'refund_reason',
        'status',
        'paid_at',
        'refunded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'financial_record_ids' => 'array',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    protected $appends = ['net_amount'];

    protected static function booted(): void
    {
        static::created(function (self $payment): void {
            if (! $payment->payment_no) {
                $year = (int) ($payment->created_at ?? now())->year;
                $payment->forceFill([
                    'payment_no' => config('finance.payment_prefix', 'RCPT').'-'.$year.'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
                ])->saveQuietly();
            }
        });
    }

    public function isRefunded(): bool
    {
        return $this->status === self::STATUS_REFUNDED;
    }

    public function isPartiallyRefunded(): bool
    {
        return $this->status === self::STATUS_PARTIALLY_REFUNDED;
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_PARTIALLY_REFUNDED], true);
    }

    public function getNetAmountAttribute(): float
    {
        return max(0, round((float) $this->amount - (float) ($this->refunded_amount ?? 0), 2));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return HasMany<PaymentRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    /** @return HasManyThrough<FinancialRecord, PaymentAllocation, $this> */
    public function invoices(): HasManyThrough
    {
        return $this->hasManyThrough(
            FinancialRecord::class,
            PaymentAllocation::class,
            'payment_id',
            'id',
            'id',
            'financial_record_id',
        );
    }

    public function scopePaid($query)
    {
        return $query->whereIn('status', [self::STATUS_PAID, self::STATUS_PARTIALLY_REFUNDED]);
    }

    /**
     * Family payments have no single student, so centre scoping must fall back
     * to the invoices the payment is allocated to.
     */
    public function scopeForActiveCentre(Builder $query): Builder
    {
        $centreId = ActiveCentre::id();

        if (! $centreId) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($centreId) {
            $query->whereHas('student', fn (Builder $student) => $student->where('centre_id', $centreId))
                ->orWhereHas('allocations.invoice.student', fn (Builder $student) => $student->where('centre_id', $centreId));
        });
    }
}
