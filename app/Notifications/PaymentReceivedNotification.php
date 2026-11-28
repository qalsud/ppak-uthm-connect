<?php

namespace App\Notifications;

use App\Models\Payment;

class PaymentReceivedNotification extends BaseNotification
{
    public function __construct(private Payment $payment) {}

    public function category(): string
    {
        return self::CATEGORY_PAYMENTS;
    }

    public function studentId(): ?int
    {
        return $this->payment->student_id;
    }

    public function title(): string
    {
        return __('finance.payment_received_title');
    }

    public function body(): string
    {
        return __('finance.payment_received_body', [
            'parent' => $this->payment->user?->name ?? '',
            'amount' => number_format((float) $this->payment->amount, 2),
            'method' => __(config('finance.payment_methods.'.$this->payment->method, 'finance.methods.other')),
        ]);
    }

    public function url(): ?string
    {
        return route('admin.transactions.index');
    }
}
