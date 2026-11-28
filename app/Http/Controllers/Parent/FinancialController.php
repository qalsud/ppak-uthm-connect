<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Services\Finance\StatementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinancialController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $year = (int) $request->query('year', now()->year);
        $year = max(now()->year - 5, min(now()->year + 1, $year));

        $children = $user->students()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'class', 'centre_id']);

        $studentIds = $children->pluck('id');

        $invoices = FinancialRecord::query()
            ->whereIn('student_id', $studentIds)
            ->where('billing_year', $year)
            ->whereNotIn('status', [FinancialRecord::STATUS_DRAFT, FinancialRecord::STATUS_VOID])
            ->with(['items', 'allocations.payment:id,payment_no,method,status,paid_at,reference', 'billingRun:id,status'])
            ->orderBy('billing_month')
            ->orderBy('id')
            ->get();

        $payments = Payment::query()
            ->where('user_id', $user->id)
            ->whereYear('paid_at', $year)
            ->whereIn('status', [
                Payment::STATUS_PAID,
                Payment::STATUS_PARTIALLY_REFUNDED,
                Payment::STATUS_REFUNDED,
            ])
            ->with(['allocations.invoice.student:id,name,class', 'refunds'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $outstanding = FinancialRecord::query()
            ->whereIn('student_id', $studentIds)
            ->outstanding()
            ->get();

        $years = FinancialRecord::query()
            ->whereIn('student_id', $studentIds)
            ->whereNotNull('billing_year')
            ->distinct()
            ->orderByDesc('billing_year')
            ->pluck('billing_year')
            ->map(fn ($value) => (int) $value)
            ->all();

        if (! in_array(now()->year, $years, true)) {
            $years[] = now()->year;
        }

        rsort($years);

        return Inertia::render('Parent/Financials', [
            'children' => $children,
            'invoices' => $invoices->map(fn (FinancialRecord $invoice) => $this->invoicePayload($invoice)),
            'payments' => $payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'payment_no' => $payment->payment_no,
                'amount' => (float) $payment->amount,
                'net_amount' => $payment->net_amount,
                'refunded_amount' => (float) ($payment->refunded_amount ?? 0),
                'method' => $payment->method,
                'status' => $payment->status,
                'reference' => $payment->reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'invoices' => $payment->allocations->map(fn ($allocation) => [
                    'invoice_id' => $allocation->invoice?->id,
                    'invoice_no' => $allocation->invoice?->invoice_no,
                    'student' => $allocation->invoice?->student?->name,
                    'month' => $allocation->invoice?->month,
                    'year' => $allocation->invoice?->billing_year,
                    'amount' => (float) $allocation->amount,
                    'refunded_amount' => (float) $allocation->refunded_amount,
                ])->values()->all(),
                'refunds' => $payment->refunds->map(fn ($refund) => [
                    'amount' => (float) $refund->amount,
                    'reason' => $refund->reason,
                    'refunded_at' => $refund->refunded_at?->toIso8601String(),
                ])->all(),
            ]),
            'summary' => [
                'outstanding' => round((float) $outstanding->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2),
                'outstanding_count' => $outstanding->count(),
                'selected_year_billed' => round((float) $invoices->sum('amount'), 2),
                'selected_year_paid' => round((float) $invoices->sum('amount_paid'), 2),
                'selected_year_refunded' => round((float) $payments->sum('refunded_amount'), 2),
                'credit' => round((float) $payments->sum(fn (Payment $payment) => max(
                    0,
                    (float) $payment->net_amount - (float) $payment->allocations->sum(
                        fn ($allocation) => (float) $allocation->amount - (float) $allocation->refunded_amount,
                    ),
                )), 2),
            ],
            'filters' => ['year' => $year],
            'years' => $years,
            'paymentMethods' => config('finance.payment_methods'),
        ]);
    }

    public function receipt(Request $request, FinancialRecord $record)
    {
        abort_unless(
            $record->student()->where('parent_id', $request->user()->id)->exists(),
            403,
        );
        abort_unless(in_array($record->status, [FinancialRecord::STATUS_PAID, FinancialRecord::STATUS_PARTIAL], true), 404);

        $record->load(['student.parent', 'student.centre', 'items', 'allocations.payment']);

        if ($record->isPaid()) {
            $record->forceFill(['ReceiptGenerated' => true])->save();
        }

        $pdf = Pdf::loadView('pdf.financial-receipt', [
            'record' => $record,
            'issuedAt' => now(),
        ]);

        return $pdf->download('invoice-'.$record->invoice_no.'.pdf');
    }

    public function statement(Request $request, StatementService $statements)
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        $year = (int) ($data['year'] ?? now()->year);
        $statement = $statements->forParent($request->user(), $year);

        return $statements->pdf($statement)->download('ppak-statement-'.$year.'.pdf');
    }

    /** @return array<string, mixed> */
    private function invoicePayload(FinancialRecord $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no,
            'student_id' => $invoice->student_id,
            'billing_year' => $invoice->billing_year,
            'billing_month' => $invoice->billing_month,
            'month' => $invoice->month,
            'due_on' => $invoice->due_on?->toDateString(),
            'status' => $invoice->status,
            'subtotal' => (float) $invoice->subtotal,
            'discount_total' => (float) $invoice->discount_total,
            'amount' => (float) $invoice->amount,
            'amount_paid' => (float) $invoice->amount_paid,
            'balance' => $invoice->balance,
            'paid_on' => $invoice->paid_on?->toDateString(),
            'notes' => $invoice->notes,
            'overdue' => $invoice->isOverdue(),
            'items' => $invoice->items->map(fn ($item) => [
                'id' => $item->id,
                'kind' => $item->kind,
                'description' => $item->description,
                'category' => $item->category,
                'quantity' => (float) $item->quantity,
                'unit_amount' => (float) $item->unit_amount,
                'total' => (float) $item->total,
            ])->values()->all(),
            'payments' => $invoice->allocations->map(fn ($allocation) => [
                'payment_no' => $allocation->payment?->payment_no,
                'method' => $allocation->payment?->method,
                'status' => $allocation->payment?->status,
                'paid_at' => $allocation->payment?->paid_at?->toIso8601String(),
                'amount' => (float) $allocation->amount,
                'refunded_amount' => (float) $allocation->refunded_amount,
            ])->values()->all(),
        ];
    }
}
