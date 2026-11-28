<?php

namespace App\Notifications;

use App\Models\BillingRun;
use App\Models\FinancialRecord;
use Illuminate\Support\Collection;

class InvoicesPublishedNotification extends BaseNotification
{
    /** @param Collection<int, FinancialRecord> $invoices */
    public function __construct(
        private Collection $invoices,
        private BillingRun $run,
    ) {}

    public function category(): string
    {
        return self::CATEGORY_FEES;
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
        return $this->invoices->count() === 1 ? $this->invoices->first()->student_id : null;
    }

    public function title(): string
    {
        return __('finance.invoices_published_title');
    }

    public function body(): string
    {
        $first = $this->invoices->first();

        return __('finance.invoices_published_body', [
            'count' => $this->invoices->count(),
            'amount' => number_format((float) $this->invoices->sum(fn (FinancialRecord $invoice) => $invoice->balance), 2),
            'month' => $first ? $first->month : $this->run->billing_month,
            'year' => $this->run->billing_year,
        ]);
    }

    public function url(): ?string
    {
        return route('parent.financials.index');
    }
}
