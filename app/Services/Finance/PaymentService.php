<?php

namespace App\Services\Finance;

use App\Models\ActivityLog;
use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Notifications\PaymentCompletedNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Notifications\PaymentRefundedNotification;
use App\Support\AdminNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private InvoiceService $invoices) {}

    /**
     * Create a pending Stripe payment plus the intended invoice allocations.
     *
     * @param  array<int, int>  $invoiceIds
     */
    public function createPending(User $parent, array $invoiceIds): Payment
    {
        return DB::transaction(function () use ($parent, $invoiceIds) {
            $invoices = $this->parentInvoices($parent, $invoiceIds);
            $amount = round($invoices->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'invoices' => __('payments.nothing_due'),
                ]);
            }

            $payment = Payment::create([
                'user_id' => $parent->id,
                'student_id' => $invoices->pluck('student_id')->unique()->count() === 1
                    ? $invoices->first()->student_id
                    : null,
                'amount' => $amount,
                'method' => 'stripe',
                'status' => Payment::STATUS_PENDING,
                'financial_record_ids' => $invoices->pluck('id')->values()->all(),
            ]);

            $payment->forceFill([
                'payment_no' => $this->invoices->paymentNumber($payment),
            ])->save();

            foreach ($invoices as $invoice) {
                $payment->allocations()->create([
                    'financial_record_id' => $invoice->id,
                    'amount' => $invoice->balance,
                ]);
            }

            return $payment->fresh(['allocations.invoice']);
        });
    }

    /**
     * Record an offline payment (cash, bank, cheque, other) and allocate it.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $invoiceIds
     */
    public function recordManual(User $actor, array $data, array $invoiceIds = []): Payment
    {
        $parent = User::query()->findOrFail($data['user_id']);
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('finance.amount_must_be_positive')]);
        }

        $payment = DB::transaction(function () use ($actor, $parent, $data, $invoiceIds, $amount) {
            $payment = Payment::create([
                'user_id' => $parent->id,
                'student_id' => null,
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'received_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
                'status' => Payment::STATUS_PAID,
                'paid_at' => $data['paid_at'] ?? now(),
            ]);

            $payment->forceFill([
                'payment_no' => $this->invoices->paymentNumber($payment),
            ])->save();

            $remaining = $amount;

            if ($invoiceIds !== []) {
                $invoices = $this->parentInvoices($parent, $invoiceIds);

                foreach ($invoices as $invoice) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $allocated = min($invoice->balance, $remaining);

                    if ($allocated <= 0) {
                        continue;
                    }

                    $payment->allocations()->create([
                        'financial_record_id' => $invoice->id,
                        'amount' => $allocated,
                    ]);
                    $remaining -= $allocated;
                }
            } else {
                $remaining = $this->autoAllocate($payment, $remaining);
            }

            $payment->update([
                'financial_record_ids' => $payment->allocations()->pluck('financial_record_id')->all(),
            ]);

            $this->recalculateInvoices($payment->allocations()->pluck('financial_record_id')->unique());

            return $payment->fresh(['allocations.invoice.student', 'user']);
        });

        $this->notifyPaid($payment);

        return $payment;
    }

    public function complete(Payment $payment): Payment
    {
        if ($payment->isPaid()) {
            return $payment->fresh();
        }

        $result = DB::transaction(function () use ($payment) {
            $claimed = Payment::query()
                ->whereKey($payment->getKey())
                ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_FAILED])
                ->update([
                    'status' => Payment::STATUS_PAID,
                    'paid_at' => now(),
                ]);

            if ($claimed === 0) {
                return null;
            }

            $payment = $payment->fresh();

            if ($payment->allocations()->doesntExist()) {
                $this->hydrateLegacyAllocations($payment);
            }

            if ($payment->allocations()->doesntExist()) {
                $this->autoAllocate($payment, (float) $payment->amount);
            }

            $payment->update([
                'financial_record_ids' => $payment->allocations()->pluck('financial_record_id')->all(),
            ]);

            $this->recalculateInvoices($payment->allocations()->pluck('financial_record_id')->unique());

            return $payment->fresh(['allocations.invoice.student', 'user']);
        });

        if ($result === null) {
            return $payment->fresh();
        }

        $this->notifyPaid($result);

        return $result;
    }

    public function fail(Payment $payment): Payment
    {
        if ($payment->status === Payment::STATUS_PENDING) {
            $payment->update(['status' => Payment::STATUS_FAILED]);
        }

        return $payment->fresh();
    }

    /**
     * Refund part or all of a payment. Allocations are reduced from newest to
     * oldest and every affected invoice is recalculated.
     */
    public function refund(
        Payment $payment,
        float $amount,
        ?string $reason = null,
        ?string $stripeRefundId = null,
        ?User $actor = null,
    ): Payment {
        $amount = round($amount, 2);

        if ($amount <= 0 || $amount > (float) $payment->net_amount) {
            throw ValidationException::withMessages([
                'amount' => __('finance.invalid_refund_amount'),
            ]);
        }

        $affected = [];

        $result = DB::transaction(function () use ($payment, $amount, $reason, $stripeRefundId, $actor, &$affected) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->allocations()->doesntExist()) {
                $this->hydrateLegacyAllocations($payment);
            }

            $remaining = $amount;

            $allocations = $payment->allocations()->orderByDesc('id')->get();

            foreach ($allocations as $allocation) {
                if ($remaining <= 0) {
                    break;
                }

                $net = (float) $allocation->amount - (float) $allocation->refunded_amount;

                if ($net <= 0) {
                    continue;
                }

                $reduce = min($net, $remaining);
                $allocation->update([
                    'refunded_amount' => (float) $allocation->refunded_amount + $reduce,
                ]);

                $remaining -= $reduce;
                $affected[$allocation->financial_record_id] = true;
            }

            PaymentRefund::create([
                'payment_id' => $payment->id,
                'amount' => $amount,
                'reason' => $reason,
                'stripe_refund_id' => $stripeRefundId,
                'refunded_by' => $actor?->id,
                'refunded_at' => now(),
            ]);

            $refunded = round((float) $payment->refunded_amount + $amount, 2);

            $payment->update([
                'refunded_amount' => $refunded,
                'refund_reason' => $reason,
                'refund_id' => $payment->refund_id ?? $stripeRefundId,
                'refunded_at' => now(),
                'status' => $refunded + 0.005 >= (float) $payment->amount
                    ? Payment::STATUS_REFUNDED
                    : Payment::STATUS_PARTIALLY_REFUNDED,
            ]);

            $this->recalculateInvoices(collect(array_keys($affected)));

            return $payment->fresh(['allocations.invoice', 'refunds']);
        });

        Notification::send($result->user, new PaymentRefundedNotification($result));
        AdminNotifier::send(new PaymentRefundedNotification($result));

        return $result;
    }

    /** @return Collection<int, FinancialRecord> */
    public function coveredInvoices(Payment $payment): Collection
    {
        if ($payment->allocations()->exists()) {
            return $payment->allocations()
                ->with('invoice.student')
                ->get()
                ->pluck('invoice')
                ->filter()
                ->values();
        }

        $ids = $payment->financial_record_ids ?? [];

        if ($ids !== []) {
            return FinancialRecord::query()
                ->whereIn('id', $ids)
                ->with('student')
                ->orderBy('billing_year')
                ->orderBy('billing_month')
                ->get();
        }

        return $payment->student
            ? $payment->student->financialRecords()->where('status', FinancialRecord::STATUS_PAID)->get()
            : collect();
    }

    /** @param iterable<int, int> $ids */
    public function recalculateInvoices(iterable $ids): void
    {
        FinancialRecord::query()
            ->whereIn('id', collect($ids)->filter()->unique())
            ->get()
            ->each(fn (FinancialRecord $invoice) => $this->invoices->recalculate($invoice));
    }

    /** @return Collection<int, array{payment: Payment, available: float<0.01, max>}> */
    public function availableCreditFor(User $parent): Collection
    {
        return Payment::query()
            ->where('user_id', $parent->id)
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])
            ->with('allocations')
            ->get()
            ->map(function (Payment $payment) {
                $allocated = $payment->allocations->sum(
                    fn (PaymentAllocation $allocation) => (float) $allocation->amount - (float) $allocation->refunded_amount
                );
                $available = round($payment->net_amount - $allocated, 2);

                return ['payment' => $payment, 'available' => $available];
            })
            ->filter(fn (array $row) => $row['available'] >= 0.01)
            ->values();
    }

    public function applyCredit(Payment $payment, FinancialRecord $invoice, float $amount, User $actor): void
    {
        $amount = round($amount, 2);

        if ($amount <= 0 || $amount > $invoice->balance) {
            throw ValidationException::withMessages([
                'amount' => __('finance.invalid_credit_amount'),
            ]);
        }

        if (! $payment->isPaid()) {
            throw ValidationException::withMessages([
                'payment_id' => __('finance.invalid_credit_amount'),
            ]);
        }

        $allocated = $payment->allocations->sum(
            fn (PaymentAllocation $allocation) => (float) $allocation->amount - (float) $allocation->refunded_amount
        );
        $available = round($payment->net_amount - $allocated, 2);

        if ($amount > $available) {
            throw ValidationException::withMessages([
                'amount' => __('finance.invalid_credit_amount'),
            ]);
        }

        DB::transaction(function () use ($payment, $invoice, $amount) {
            $payment->allocations()->create([
                'financial_record_id' => $invoice->id,
                'amount' => $amount,
            ]);

            $payment->update([
                'financial_record_ids' => $payment->allocations()->pluck('financial_record_id')->unique()->values()->all(),
            ]);

            $this->invoices->recalculate($invoice);
        });

        ActivityLog::record('payment.credit_applied', $invoice, $invoice->invoice_no, [
            'payment_id' => $payment->id,
            'amount' => $amount,
            'by' => $actor->id,
        ]);
    }

    private function autoAllocate(Payment $payment, float $remaining): float
    {
        if ($remaining <= 0) {
            return 0;
        }

        $query = FinancialRecord::query()
            ->outstanding()
            ->when($payment->student_id, fn ($q, $studentId) => $q->where('student_id', $studentId))
            ->when(! $payment->student_id, fn ($q) => $q->whereHas(
                'student',
                fn ($student) => $student->where('parent_id', $payment->user_id),
            ))
            ->orderBy('due_on')
            ->orderBy('id');

        foreach ($query->get() as $invoice) {
            if ($remaining <= 0) {
                break;
            }

            $allocated = min($invoice->balance, $remaining);

            if ($allocated <= 0) {
                continue;
            }

            $payment->allocations()->create([
                'financial_record_id' => $invoice->id,
                'amount' => $allocated,
            ]);
            $remaining -= $allocated;
        }

        return max(0, $remaining);
    }

    private function hydrateLegacyAllocations(Payment $payment): void
    {
        $ids = $payment->financial_record_ids ?? [];

        if ($ids === []) {
            return;
        }

        $remaining = (float) $payment->amount;

        foreach (FinancialRecord::query()->whereIn('id', $ids)->get() as $invoice) {
            if ($remaining <= 0) {
                break;
            }

            $allocated = min($invoice->balance > 0 ? $invoice->balance : (float) $invoice->amount, $remaining);

            if ($allocated <= 0) {
                continue;
            }

            $payment->allocations()->firstOrCreate(
                ['financial_record_id' => $invoice->id],
                ['amount' => $allocated],
            );
            $remaining -= $allocated;
        }
    }

    /** @param array<int, int> $invoiceIds */
    private function parentInvoices(User $parent, array $invoiceIds): Collection
    {
        $invoices = FinancialRecord::query()
            ->whereIn('id', $invoiceIds)
            ->outstanding()
            ->whereHas('student', fn ($query) => $query->where('parent_id', $parent->id))
            ->with('student')
            ->get();

        if ($invoices->count() !== count(array_unique($invoiceIds))) {
            throw ValidationException::withMessages([
                'invoices' => __('finance.invalid_invoice_selection'),
            ]);
        }

        return $invoices;
    }

    private function notifyPaid(Payment $payment): void
    {
        Notification::send($payment->user, new PaymentCompletedNotification($payment));
        AdminNotifier::send(new PaymentReceivedNotification($payment));
    }
}
