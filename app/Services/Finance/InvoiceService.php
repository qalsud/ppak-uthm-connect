<?php

namespace App\Services\Finance;

use App\Models\ActivityLog;
use App\Models\FeeItem;
use App\Models\FinancialRecord;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    /**
     * Recalculate the invoice totals and its paid/partial status from the
     * current line items and payment allocations.
     */
    public function recalculate(FinancialRecord $invoice): FinancialRecord
    {
        $items = $invoice->items()->get();

        if ($items->isEmpty()) {
            // Legacy/manual invoices may have a total but no line items yet.
            $subtotal = (float) $invoice->subtotal > 0 ? (float) $invoice->subtotal : (float) $invoice->amount;
            $discount = (float) $invoice->discount_total;
            $amount = max(0, round($subtotal - $discount, 2));
        } else {
            $subtotal = $items
                ->where('kind', InvoiceItem::KIND_CHARGE)
                ->sum(fn (InvoiceItem $item) => (float) $item->total);
            $discount = $items
                ->where('kind', InvoiceItem::KIND_DISCOUNT)
                ->sum(fn (InvoiceItem $item) => (float) $item->total);
            $amount = max(0, round($subtotal - $discount, 2));
        }

        $allocations = $invoice->allocations()
            ->with('payment:id,status,paid_at')
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [
                Payment::STATUS_PAID,
                Payment::STATUS_PARTIALLY_REFUNDED,
                Payment::STATUS_REFUNDED,
            ]))
            ->get();

        $paid = max(0, round($allocations->sum(
            fn ($allocation) => (float) $allocation->amount - (float) $allocation->refunded_amount
        ), 2));

        $status = $invoice->status;

        if (! $invoice->isDraft() && ! $invoice->isVoid()) {
            $status = match (true) {
                $amount <= 0 => FinancialRecord::STATUS_PAID,
                $paid + 0.005 >= $amount => FinancialRecord::STATUS_PAID,
                $paid > 0 => FinancialRecord::STATUS_PARTIAL,
                default => FinancialRecord::STATUS_UNPAID,
            };
        }

        $latestPaidAt = $allocations
            ->filter(fn ($allocation) => (float) $allocation->amount > (float) $allocation->refunded_amount)
            ->map(fn ($allocation) => $allocation->payment?->paid_at)
            ->filter()
            ->sortDesc()
            ->first();

        $invoice->fill([
            'subtotal' => round($subtotal, 2),
            'discount_total' => round($discount, 2),
            'amount' => $amount,
            'amount_paid' => $paid,
            'status' => $status,
            'paid_on' => $status === FinancialRecord::STATUS_PAID
                ? ($latestPaidAt?->toDateString() ?? $invoice->paid_on?->toDateString() ?? today()->toDateString())
                : null,
            'ReceiptGenerated' => $status === FinancialRecord::STATUS_PAID,
        ]);

        $invoice->saveQuietly();

        return $invoice->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createInvoice(array $attributes, array $items, User $actor): FinancialRecord
    {
        return DB::transaction(function () use ($attributes, $items, $actor) {
            $year = (int) $attributes['billing_year'];
            $month = (int) $attributes['billing_month'];

            $invoice = FinancialRecord::create([
                'billing_year' => $year,
                'billing_month' => $month,
                'month' => $this->monthName($month),
                'status' => FinancialRecord::STATUS_UNPAID,
                'issued_at' => now(),
                'subtotal' => 0,
                'discount_total' => 0,
                'amount' => 0,
                'amount_paid' => 0,
                ...$attributes,
            ]);

            $invoice->forceFill([
                'invoice_no' => $this->invoiceNumber($invoice),
            ])->save();

            foreach ($items as $item) {
                $this->createItem($invoice, $item, $actor);
            }

            return $this->recalculate($invoice);
        });
    }

    /** @param array<string, mixed> $data */
    public function addItem(FinancialRecord $invoice, array $data, User $actor): InvoiceItem
    {
        $item = $this->createItem($invoice, $data, $actor);

        $this->recalculate($invoice);

        ActivityLog::record('invoice.item_added', $invoice, $item->description, [
            'amount' => $item->total,
            'kind' => $item->kind,
            'reason' => $item->reason,
        ]);

        return $item;
    }

    /** @param array<string, mixed> $data */
    public function updateItem(InvoiceItem $item, array $data, User $actor): InvoiceItem
    {
        $before = ['description' => $item->description, 'total' => (float) $item->total];

        $quantity = (float) ($data['quantity'] ?? $item->quantity);
        $unit = (float) ($data['unit_amount'] ?? $item->unit_amount);

        $item->update([
            'description' => $data['description'] ?? $item->description,
            'quantity' => $quantity,
            'unit_amount' => $unit,
            'total' => round($quantity * $unit, 2),
            'reason' => $data['reason'] ?? $item->reason,
            'category' => $data['category'] ?? $item->category,
        ]);

        $this->recalculate($item->invoice);

        ActivityLog::record('invoice.item_updated', $item->invoice, $item->description, [
            'before' => $before,
            'after' => ['description' => $item->description, 'total' => (float) $item->total],
            'by' => $actor->id,
        ]);

        return $item->fresh();
    }

    public function removeItem(InvoiceItem $item, User $actor): void
    {
        $invoice = $item->invoice;

        ActivityLog::record('invoice.item_removed', $invoice, $item->description, [
            'amount' => $item->total,
            'by' => $actor->id,
        ]);

        $item->delete();

        $this->recalculate($invoice);
    }

    public function addProratedItem(
        FinancialRecord $invoice,
        float $monthlyAmount,
        string $from,
        string $to,
        User $actor,
    ): InvoiceItem {
        $periodStart = Carbon::create($invoice->billing_year, $invoice->billing_month, 1)->startOfDay();
        $periodEnd = $periodStart->copy()->endOfMonth()->startOfDay();

        $start = Carbon::parse($from)->startOfDay()->max($periodStart);
        $end = Carbon::parse($to)->startOfDay()->min($periodEnd);

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'from' => __('finance.invalid_proration_range'),
            ]);
        }

        $days = (int) $start->diffInDays($end) + 1;
        $amount = round($monthlyAmount * ($days / $periodStart->daysInMonth), 2);

        return $this->addItem($invoice, [
            'kind' => InvoiceItem::KIND_CHARGE,
            'source' => 'custom',
            'description' => __('finance.prorated_item', [
                'from' => $start->format('d/m/Y'),
                'to' => $end->format('d/m/Y'),
            ]),
            'category' => 'tuition',
            'quantity' => 1,
            'unit_amount' => $amount,
            'reason' => __('finance.prorated_reason', [
                'days' => $days,
                'monthly' => number_format($monthlyAmount, 2),
            ]),
        ], $actor);
    }

    public function publish(FinancialRecord $invoice): FinancialRecord
    {
        if ($invoice->invoice_no === null) {
            $invoice->invoice_no = $this->invoiceNumber($invoice);
        }

        $invoice->issued_at ??= now();

        if ($invoice->isDraft()) {
            $invoice->status = FinancialRecord::STATUS_UNPAID;
        }

        $invoice->save();

        return $this->recalculate($invoice);
    }

    public function void(FinancialRecord $invoice, User $actor, ?string $reason = null): FinancialRecord
    {
        if ((float) $invoice->amount_paid > 0) {
            throw ValidationException::withMessages([
                'invoice' => __('finance.void_requires_refund'),
            ]);
        }

        $invoice->update([
            'status' => FinancialRecord::STATUS_VOID,
            'voided_at' => now(),
            'notes' => $reason ?: $invoice->notes,
        ]);

        ActivityLog::record('invoice.voided', $invoice, $invoice->invoice_no, [
            'reason' => $reason,
            'by' => $actor->id,
        ]);

        return $invoice->refresh();
    }

    public function invoiceNumber(FinancialRecord $invoice): string
    {
        $prefix = config('finance.invoice_prefix', 'INV');

        return $prefix.'-'.$invoice->billing_year.'-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT);
    }

    public function paymentNumber(Payment $payment): string
    {
        $prefix = config('finance.payment_prefix', 'RCPT');
        $year = (int) ($payment->created_at ?? now())->year;

        return $prefix.'-'.$year.'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT);
    }

    public function monthName(int $month): string
    {
        return Carbon::create(null, $month, 1)->format('F');
    }

    /** @param array<string, mixed> $data */
    private function createItem(FinancialRecord $invoice, array $data, User $actor): InvoiceItem
    {
        $feeItem = isset($data['fee_item_id'])
            ? FeeItem::query()->find($data['fee_item_id'])
            : null;

        $kind = $data['kind'] ?? InvoiceItem::KIND_CHARGE;
        $quantity = (float) ($data['quantity'] ?? 1);
        $unit = (float) ($data['unit_amount'] ?? ($feeItem ? $feeItem->default_amount : 0));
        $description = $data['description'] ?? ($feeItem ? $feeItem->name : __('finance.custom_item'));

        return $invoice->items()->create([
            'fee_item_id' => $feeItem?->id,
            'kind' => $kind,
            'source' => $data['source'] ?? ($feeItem ? 'catalogue' : 'custom'),
            'description' => $description,
            'category' => $data['category'] ?? ($feeItem ? $feeItem->category : null),
            'quantity' => $quantity,
            'unit_amount' => $unit,
            'total' => round($quantity * $unit, 2),
            'reason' => $data['reason'] ?? null,
            'created_by' => $actor->id,
        ]);
    }
}
