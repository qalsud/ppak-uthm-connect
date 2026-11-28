<?php

namespace App\Services\Finance;

use App\Models\FinancialRecord;
use App\Models\InvoiceItem;
use App\Models\Payment;
use Illuminate\Support\Collection;

class FinanceReportService
{
    /**
     * @param  array{year?: int|null, month?: int|null, centre_id?: int|null, class?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function data(array $filters): array
    {
        $year = (int) ($filters['year'] ?? now()->year);
        $month = $filters['month'] ?? null;
        $centreId = $filters['centre_id'] ?? null;
        $class = $filters['class'] ?? null;

        $invoices = FinancialRecord::query()
            ->where('billing_year', $year)
            ->when($month, fn ($query, $value) => $query->where('billing_month', $value))
            ->when($centreId, fn ($query, $value) => $query->whereHas('student', fn ($student) => $student->where('centre_id', $value)))
            ->when($class, fn ($query, $value) => $query->whereHas('student', fn ($student) => $student->where('class', $value)))
            ->whereNotIn('status', [FinancialRecord::STATUS_DRAFT, FinancialRecord::STATUS_VOID])
            ->with(['student:id,name,class,centre_id', 'items'])
            ->get();

        $payments = Payment::query()
            ->whereYear('paid_at', $year)
            ->when($centreId, fn ($query, $value) => $query->whereHas('allocations.invoice.student', fn ($student) => $student->where('centre_id', $value)))
            ->when($class, fn ($query, $value) => $query->whereHas('allocations.invoice.student', fn ($student) => $student->where('class', $value)))
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED, Payment::STATUS_REFUNDED])
            ->get();

        $outstanding = $invoices->filter(fn (FinancialRecord $invoice) => $invoice->balance > 0);

        return [
            'filters' => [
                'year' => $year,
                'month' => $month,
                'centre_id' => $centreId,
                'class' => $class,
            ],
            'summary' => [
                'billed' => round((float) $invoices->sum('amount'), 2),
                'collected' => round((float) $invoices->sum('amount_paid'), 2),
                'outstanding' => round((float) $outstanding->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2),
                'overdue' => round((float) $outstanding->filter(fn (FinancialRecord $invoice) => $invoice->isOverdue())->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2),
                'invoice_count' => $invoices->count(),
                'outstanding_count' => $outstanding->count(),
                'payment_count' => $payments->count(),
            ],
            'aging' => $this->aging($outstanding),
            'byClass' => $this->byClass($invoices),
            'byItem' => $this->byItem($invoices),
            'byMethod' => $this->byMethod($payments),
        ];
    }

    /** @param Collection<int, FinancialRecord> $outstanding */
    private function aging(Collection $outstanding): array
    {
        $buckets = collect(config('finance.aging_buckets', []))->map(function (array $bucket) use ($outstanding) {
            $rows = $outstanding->filter(function (FinancialRecord $invoice) use ($bucket) {
                if ($invoice->due_on === null) {
                    return $bucket['key'] === 'current';
                }

                $days = (int) $invoice->due_on->startOfDay()->diffInDays(today()->startOfDay(), false);
                $days = max(0, $days);

                if ($bucket['key'] === 'current') {
                    return $days === 0;
                }

                return ($bucket['min'] === null || $days >= $bucket['min'])
                    && ($bucket['max'] === null || $days <= $bucket['max']);
            });

            return [
                'key' => $bucket['key'],
                'label' => $bucket['label'],
                'count' => $rows->count(),
                'amount' => round((float) $rows->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2),
            ];
        })->all();

        return $buckets;
    }

    /** @param Collection<int, FinancialRecord> $invoices */
    private function byClass(Collection $invoices): array
    {
        return $invoices
            ->groupBy(function (FinancialRecord $invoice) {
                $student = $invoice->student;

                return $student ? $student->class : '—';
            })
            ->map(fn (Collection $rows, string $class) => [
                'class' => $class,
                'count' => $rows->count(),
                'billed' => round((float) $rows->sum('amount'), 2),
                'collected' => round((float) $rows->sum('amount_paid'), 2),
                'outstanding' => round((float) $rows->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2),
            ])
            ->sortByDesc('billed')
            ->values()
            ->all();
    }

    /** @param Collection<int, FinancialRecord> $invoices */
    private function byItem(Collection $invoices): array
    {
        $items = $invoices->flatMap->items;

        return $items
            ->groupBy(fn (InvoiceItem $item) => $item->category ?: $item->description)
            ->map(fn (Collection $rows, string $category) => [
                'category' => $category,
                'count' => $rows->count(),
                'charges' => round((float) $rows->where('kind', InvoiceItem::KIND_CHARGE)->sum('total'), 2),
                'discounts' => round((float) $rows->where('kind', InvoiceItem::KIND_DISCOUNT)->sum('total'), 2),
                'net' => round((float) $rows->sum(fn (InvoiceItem $item) => $item->signedTotal()), 2),
            ])
            ->sortByDesc('net')
            ->values()
            ->all();
    }

    /** @param Collection<int, Payment> $payments */
    private function byMethod(Collection $payments): array
    {
        return $payments
            ->groupBy('method')
            ->map(fn (Collection $rows, string $method) => [
                'method' => $method,
                'label' => __(config('finance.payment_methods.'.$method, 'finance.methods.other')),
                'count' => $rows->count(),
                'gross' => round((float) $rows->sum('amount'), 2),
                'refunded' => round((float) $rows->sum('refunded_amount'), 2),
                'net' => round((float) $rows->sum(fn (Payment $payment) => $payment->net_amount), 2),
            ])
            ->sortByDesc('net')
            ->values()
            ->all();
    }

    /**
     * @param  array{year?: int|null, month?: int|null, centre_id?: int|null, class?: string|null}  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public function exportRows(string $type, array $filters): array
    {
        $data = $this->data($filters);

        if ($type === 'aged') {
            return [
                'headers' => ['Bucket', 'Invoices', 'Outstanding'],
                'rows' => collect($data['aging'])->map(fn ($row) => [$row['label'], $row['count'], $row['amount']])->all(),
            ];
        }

        return [
            'headers' => ['Class', 'Invoices', 'Billed', 'Collected', 'Outstanding'],
            'rows' => collect($data['byClass'])->map(fn ($row) => [
                $row['class'],
                $row['count'],
                $row['billed'],
                $row['collected'],
                $row['outstanding'],
            ])->all(),
        ];
    }
}
