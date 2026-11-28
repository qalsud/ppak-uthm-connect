<?php

namespace App\Services\Finance;

use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

class StatementService
{
    /** @return array<string, mixed> */
    public function forParent(User $parent, int $year): array
    {
        $children = $parent->students()
            ->active()
            ->with(['financialRecords' => fn ($query) => $query
                ->where('billing_year', $year)
                ->whereNotIn('status', [FinancialRecord::STATUS_DRAFT])
                ->with(['items', 'allocations.payment'])
                ->orderBy('billing_month')])
            ->orderBy('name')
            ->get();

        $payments = Payment::query()
            ->where('user_id', $parent->id)
            ->whereYear('paid_at', $year)
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED, Payment::STATUS_REFUNDED])
            ->with(['allocations.invoice.student', 'refunds'])
            ->orderBy('paid_at')
            ->get();

        $invoices = $children->flatMap->financialRecords;

        return [
            'parent' => $parent,
            'children' => $children,
            'invoices' => $invoices,
            'payments' => $payments,
            'year' => $year,
            'issuedAt' => now(),
            'totals' => [
                'billed' => (float) $invoices->sum('amount'),
                'paid' => (float) $invoices->sum('amount_paid'),
                'outstanding' => (float) $invoices->sum(fn (FinancialRecord $invoice) => $invoice->balance),
                'refunded' => (float) $payments->sum('refunded_amount'),
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    public function pdf(array $data): DomPdf
    {
        return Pdf::loadView('pdf.parent-statement', $data)->setPaper('a4', 'landscape');
    }
}
