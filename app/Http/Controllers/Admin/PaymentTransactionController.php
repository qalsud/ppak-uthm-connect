<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Models\User;
use App\Services\Finance\PaymentService;
use App\Services\Payments\StripeCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentTransactionController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $method = $request->query('method');
        $year = (int) $request->query('year', now()->year);
        $search = trim((string) $request->query('search', ''));

        $payments = Payment::query()
            ->with([
                'student:id,name,class',
                'user:id,name,email',
                'allocations.invoice.student:id,name,class',
                'refunds',
            ])
            ->forActiveCentre()
            ->whereYear('created_at', $year)
            ->when(in_array($status, [
                Payment::STATUS_PENDING,
                Payment::STATUS_PAID,
                Payment::STATUS_FAILED,
                Payment::STATUS_REFUNDED,
                Payment::STATUS_PARTIALLY_REFUNDED,
            ], true), fn ($query) => $query->where('status', $status))
            ->when($method && array_key_exists($method, config('finance.payment_methods')), fn ($query) => $query->where('method', $method))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->whereHas('student', fn ($student) => $student->whereLike('name', "%{$search}%"))
                    ->orWhereHas('user', fn ($user) => $user->whereLike('name', "%{$search}%"))
                    ->orWhereLike('payment_no', "%{$search}%")
                    ->orWhereLike('reference', "%{$search}%")
                    ->orWhereLike('stripe_session_id', "%{$search}%");
            }))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Payment $payment) => [
                'id' => $payment->id,
                'payment_no' => $payment->payment_no,
                'amount' => (float) $payment->amount,
                'net_amount' => $payment->net_amount,
                'refunded_amount' => (float) ($payment->refunded_amount ?? 0),
                'method' => $payment->method,
                'reference' => $payment->reference,
                'status' => $payment->status,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'refunded_at' => $payment->refunded_at?->toIso8601String(),
                'refund_reason' => $payment->refund_reason,
                'stripe_session_id' => $payment->stripe_session_id,
                'student' => $payment->student?->only(['id', 'name', 'class']),
                'user' => $payment->user?->only(['id', 'name', 'email']),
                'covered' => $payment->allocations
                    ->filter(fn ($allocation) => $allocation->invoice !== null)
                    ->map(fn ($allocation) => [
                        'id' => $allocation->invoice->id,
                        'invoice_no' => $allocation->invoice->invoice_no,
                        'month' => $allocation->invoice->month,
                        'year' => $allocation->invoice->billing_year,
                        'student' => $allocation->invoice->student?->name,
                        'amount' => (float) $allocation->amount,
                        'refunded_amount' => (float) $allocation->refunded_amount,
                    ])
                    ->values()
                    ->all(),
                'refunds' => $payment->refunds->map(fn ($refund) => [
                    'id' => $refund->id,
                    'amount' => (float) $refund->amount,
                    'reason' => $refund->reason,
                    'refunded_at' => $refund->refunded_at?->toIso8601String(),
                ])->all(),
            ]);

        $base = Payment::query()
            ->forActiveCentre()
            ->whereYear('created_at', $year);

        return Inertia::render('Admin/Transactions', [
            'payments' => $payments,
            'signals' => [
                'collected' => (float) (clone $base)->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])->sum('amount'),
                'refunded' => (float) (clone $base)->sum('refunded_amount'),
                'paid_count' => (clone $base)->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])->count(),
                'refunded_count' => (clone $base)->whereIn('status', [Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED])->count(),
            ],
            'stripeConfigured' => app(StripeCheckoutService::class)->isConfigured(),
            'paymentMethods' => config('finance.payment_methods'),
            'parents' => User::query()
                ->where('role', 'parent')
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'outstandingInvoices' => FinancialRecord::query()
                ->outstanding()
                ->forActiveCentre()
                ->with('student:id,name,parent_id')
                ->orderBy('due_on')
                ->get()
                ->map(fn (FinancialRecord $invoice) => [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'month' => $invoice->month,
                    'year' => $invoice->billing_year,
                    'student' => $invoice->student?->name,
                    'parent_id' => $invoice->student?->parent_id,
                    'balance' => $invoice->balance,
                ]),
            'filters' => [
                'status' => $status ?? '',
                'method' => $method ?? '',
                'year' => $year,
                'search' => $search,
            ],
            'years' => range(now()->year - 3, now()->year + 1),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'parent')],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'method' => ['required', Rule::in(array_keys(config('finance.payment_methods')))],
            'reference' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'invoice_ids' => ['nullable', 'array'],
            'invoice_ids.*' => ['integer', 'exists:financial_records,id'],
        ]);

        $payment = app(PaymentService::class)->recordManual(
            $request->user(),
            $data,
            $data['invoice_ids'] ?? [],
        );

        ActivityLog::record('payment.recorded', $payment, $payment->payment_no, [
            'amount' => $payment->amount,
            'method' => $payment->method,
        ]);

        return back()->with('success', __('finance.payment_recorded'));
    }

    public function refund(
        Request $request,
        Payment $payment,
        StripeCheckoutService $stripe,
    ): RedirectResponse {
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $payment->isPaid()) {
            return back()->with('error', __('payments.not_refundable'));
        }

        $amount = (float) ($data['amount'] ?? $payment->net_amount);

        $lock = Cache::lock("payment-refund:{$payment->id}", 15);

        if (! $lock->get()) {
            return back()->with('error', __('payments.refund_in_progress'));
        }

        try {
            $refundId = null;

            if ($payment->method === 'stripe') {
                if (! $stripe->isConfigured()) {
                    return back()->with('error', __('payments.refund_unavailable'));
                }

                $refundId = $stripe->refund($payment, $amount);
            }

            app(PaymentService::class)->refund(
                $payment,
                $amount,
                $data['reason'] ?? null,
                $refundId,
                $request->user(),
            );
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('payments.refund_failed'));
        } finally {
            $lock->release();
        }

        ActivityLog::record('payment.refunded', $payment, $payment->payment_no, [
            'amount' => $amount,
            'refund_id' => $refundId,
        ]);

        return back()->with('success', __('payments.refunded'));
    }
}
