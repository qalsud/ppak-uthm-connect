<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use RuntimeException;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Refund as StripeRefund;
use Stripe\Stripe;

class StripeCheckoutService
{
    public function isConfigured(): bool
    {
        return (bool) config('services.stripe.secret_key')
            && (bool) config('services.stripe.publishable_key');
    }

    /**
     * Create a Stripe Checkout Session for a payment. The amount and the
     * invoice allocations are always computed and stored server-side.
     *
     * @return array{id: string, url: string}
     */
    public function createSession(Payment $payment, User $parent, ?Student $student = null): array
    {
        Stripe::setApiKey(config('services.stripe.secret_key'));

        $payment->loadMissing(['allocations.invoice.student', 'student']);
        $currency = config('services.stripe.currency', 'myr');

        $lineItems = $payment->allocations
            ->filter(fn ($allocation) => $allocation->invoice !== null)
            ->map(fn ($allocation) => [
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => (int) round((float) $allocation->amount * 100),
                    'product_data' => [
                        'name' => trim(($allocation->invoice->invoice_no ?? 'Invoice').' · '.$allocation->invoice->month.' '.$allocation->invoice->billing_year),
                        'description' => $allocation->invoice->student?->name,
                    ],
                ],
                'quantity' => 1,
            ])
            ->values()
            ->all();

        if ($lineItems === []) {
            $student ??= $payment->student;

            $lineItems = [[
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => (int) round((float) $payment->amount * 100),
                    'product_data' => [
                        'name' => 'PPAK UTHM - '.__('financials'),
                        'description' => $student?->name,
                    ],
                ],
                'quantity' => 1,
            ]];
        }

        $session = StripeSession::create([
            'payment_method_types' => ['card'],
            'mode' => 'payment',
            'line_items' => $lineItems,
            'metadata' => ['payment_id' => (string) $payment->id],
            'customer_email' => $parent->email,
            'success_url' => route('parent.payments.success', $payment).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('parent.financials.index'),
        ]);

        $payment->update(['stripe_session_id' => $session->id]);

        return ['id' => $session->id, 'url' => $session->url];
    }

    public function isSessionPaid(Payment $payment): bool
    {
        if (! $this->isConfigured() || ! $payment->stripe_session_id) {
            return false;
        }

        Stripe::setApiKey(config('services.stripe.secret_key'));

        $session = StripeSession::retrieve($payment->stripe_session_id);

        return $session->payment_status === 'paid'
            || $session->status === 'complete';
    }

    /**
     * Refund all or part of a completed payment and return the refund id.
     *
     * @throws RuntimeException when Stripe is unavailable or has no charge.
     */
    public function refund(Payment $payment, ?float $amount = null): string
    {
        if (! $this->isConfigured() || ! $payment->stripe_session_id) {
            throw new RuntimeException('Stripe is not configured for this payment.');
        }

        Stripe::setApiKey(config('services.stripe.secret_key'));

        $session = StripeSession::retrieve($payment->stripe_session_id);
        $intent = $session->payment_intent;

        if (! $intent) {
            throw new RuntimeException('The payment has no charge to refund.');
        }

        $payload = [
            'payment_intent' => is_string($intent) ? $intent : $intent->id,
        ];

        if ($amount !== null) {
            $payload['amount'] = (int) round($amount * 100);
        }

        $refund = StripeRefund::create($payload);

        return $refund->id;
    }
}
