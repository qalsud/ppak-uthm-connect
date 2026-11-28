<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Services\Finance\PaymentService;
use App\Services\Payments\PaymentCompletionService;
use App\Services\Payments\StripeCheckoutService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(
        private StripeCheckoutService $checkout,
        private PaymentCompletionService $completion,
        private PaymentService $payments,
    ) {}

    public function checkout(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'invoice_ids' => ['nullable', 'array'],
            'invoice_ids.*' => ['integer', 'exists:financial_records,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'record_ids' => ['nullable', 'array'],
            'record_ids.*' => ['integer', 'exists:financial_records,id'],
        ]);

        $invoiceIds = $validated['invoice_ids'] ?? $validated['record_ids'] ?? [];

        if ($invoiceIds === [] && ! empty($validated['student_id'])) {
            $invoiceIds = FinancialRecord::query()
                ->where('student_id', $validated['student_id'])
                ->outstanding()
                ->pluck('id')
                ->all();
        }

        if ($invoiceIds === []) {
            return back()->with('error', __('payments.nothing_due'));
        }

        if (! $this->checkout->isConfigured()) {
            return back()->with('error', __('payments.unavailable'));
        }

        try {
            $payment = $this->payments->createPending($request->user(), $invoiceIds);

            $session = $this->checkout->createSession($payment, $request->user());

            return Redirect::away($session['url']);
        } catch (\Throwable $e) {
            report($e);

            if (isset($payment)) {
                $payment->delete();
            }

            return back()->with('error', __('payments.failed'));
        }
    }

    public function success(Payment $payment): Response|RedirectResponse
    {
        abort_unless($payment->user_id === auth()->id(), 403);

        if ($payment->status === Payment::STATUS_PENDING && $this->checkout->isConfigured() && $this->checkout->isSessionPaid($payment)) {
            $this->completion->complete($payment);
        }

        $payment = $payment->fresh(['allocations.invoice.student', 'refunds', 'student']);

        return Inertia::render('Parent/PaymentSuccess', [
            'payment' => [
                'id' => $payment->id,
                'payment_no' => $payment->payment_no,
                'amount' => (float) $payment->amount,
                'net_amount' => $payment->net_amount,
                'status' => $payment->status,
                'method' => $payment->method,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'student' => $payment->student?->only(['id', 'name']),
            ],
            'records' => $this->completion->coveredRecords($payment)->map(fn (FinancialRecord $record) => [
                'id' => $record->id,
                'invoice_no' => $record->invoice_no,
                'month' => $record->month,
                'year' => $record->billing_year,
                'amount' => (float) $record->amount,
                'paid_on' => $record->paid_on?->toDateString(),
                'student' => $record->student?->name,
            ])->values(),
        ]);
    }

    public function receipt(Payment $payment)
    {
        abort_unless($payment->user_id === auth()->id(), 403);

        if (! $payment->isPaid()) {
            return back()->with('error', __('payments.not_paid'));
        }

        $payment->load(['user', 'student', 'allocations.invoice.student']);

        $pdf = Pdf::loadView('pdf.receipt', [
            'payment' => $payment,
            'records' => $this->completion->coveredRecords($payment),
            'issuedAt' => now(),
        ]);

        return $pdf->download('receipt-'.$payment->payment_no.'.pdf');
    }
}
