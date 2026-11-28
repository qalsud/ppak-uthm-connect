<?php

namespace App\Services\Payments;

use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Services\Finance\PaymentService;
use Illuminate\Support\Collection;

/**
 * Backwards-compatible facade over the finance PaymentService. Older callers
 * (webhook, success page, tests) keep the same method names.
 */
class PaymentCompletionService
{
    public function __construct(private PaymentService $payments) {}

    public function markSessionCompleted(string $stripeSessionId): ?Payment
    {
        $payment = Payment::query()
            ->where('stripe_session_id', $stripeSessionId)
            ->first();

        return $payment ? $this->complete($payment) : null;
    }

    public function markSessionFailed(string $stripeSessionId): ?Payment
    {
        $payment = Payment::query()
            ->where('stripe_session_id', $stripeSessionId)
            ->first();

        return $payment ? $this->payments->fail($payment) : null;
    }

    public function complete(Payment $payment): Payment
    {
        return $this->payments->complete($payment);
    }

    public function refund(Payment $payment, ?string $refundId = null, ?string $reason = null): Payment
    {
        if ($payment->status === Payment::STATUS_REFUNDED) {
            return $payment->fresh();
        }

        $amount = (float) $payment->net_amount;

        if ($amount <= 0) {
            return $payment->fresh();
        }

        return $this->payments->refund($payment, $amount, $reason, $refundId);
    }

    /** @return Collection<int, FinancialRecord> */
    public function coveredRecords(Payment $payment): Collection
    {
        return $this->payments->coveredInvoices($payment);
    }
}
