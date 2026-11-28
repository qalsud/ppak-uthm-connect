<?php

namespace App\Notifications;

use App\Models\Payment;

class PaymentRefundedNotification extends BaseNotification
{
    public function __construct(private Payment $payment) {}

    public function category(): string
    {
        return self::CATEGORY_PAYMENTS;
    }

    public function priority(): string
    {
        return self::PRIORITY_HIGH;
    }

    protected function emailEnabledByDefault(): bool
    {
        return true;
    }

    public function studentId(): ?int
    {
        return $this->payment->student_id;
    }

    public function title(): string
    {
        return __('finance.payment_refunded_title');
    }

    public function body(): string
    {
        return __('finance.payment_refunded_body', [
            'amount' => number_format((float) $this->payment->refunded_amount, 2),
            'reference' => $this->payment->payment_no,
        ]);
    }

    public function url(): ?string
    {
        return route('parent.financials.index');
    }
}
