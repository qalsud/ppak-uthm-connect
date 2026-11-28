<?php

namespace App\Services\Finance;

use App\Models\ActivityLog;
use App\Models\BillingRun;
use App\Models\FeeItem;
use App\Models\FinancialRecord;
use App\Models\InvoiceItem;
use App\Models\Student;
use App\Models\User;
use App\Notifications\InvoicesPublishedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class BillingRunService
{
    public function __construct(
        private PricingService $pricing,
        private InvoiceService $invoices,
    ) {}

    /**
     * Create a draft run and its draft invoices. Nothing is visible to parents
     * until publish() is called.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $feeItemIds
     * @return array{run: BillingRun, created: int, skipped: int}
     */
    public function create(User $actor, array $data, array $feeItemIds): array
    {
        $items = FeeItem::query()->active()->whereIn('id', $feeItemIds)->orderBy('sort_order')->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'fee_item_ids' => __('finance.select_at_least_one_item'),
            ]);
        }

        $students = Student::query()
            ->active()
            ->when($data['centre_id'] ?? null, fn ($query, $centreId) => $query->where('centre_id', $centreId))
            ->when($data['class'] ?? null, fn ($query, $class) => $query->where('class', $class))
            ->with('parent:id,name')
            ->orderBy('name')
            ->get();

        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'class' => __('finance.no_students_for_scope'),
            ]);
        }

        $on = Carbon::parse($data['due_on']);

        return DB::transaction(function () use ($actor, $data, $items, $students, $on) {
            $run = BillingRun::create([
                'billing_year' => (int) $data['billing_year'],
                'billing_month' => (int) $data['billing_month'],
                'due_on' => $data['due_on'],
                'centre_id' => $data['centre_id'] ?? null,
                'class' => $data['class'] ?? null,
                'status' => BillingRun::STATUS_DRAFT,
                'created_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $amounts = $this->pricing->amountsFor($students, $items, $on);
            $created = 0;
            $skipped = 0;

            foreach ($students as $student) {
                $existing = FinancialRecord::withTrashed()
                    ->where('student_id', $student->id)
                    ->where('billing_year', $run->billing_year)
                    ->where('billing_month', $run->billing_month)
                    ->first();

                if ($existing && ! $existing->trashed()) {
                    $skipped++;

                    continue;
                }

                if ($existing && $existing->trashed() && (float) $existing->amount_paid > 0) {
                    $skipped++;

                    continue;
                }

                $invoice = $existing ?: new FinancialRecord;

                if ($existing?->trashed()) {
                    $existing->restore();
                }

                $invoice->fill([
                    'student_id' => $student->id,
                    'billing_year' => $run->billing_year,
                    'billing_month' => $run->billing_month,
                    'month' => $this->invoices->monthName($run->billing_month),
                    'billing_run_id' => $run->id,
                    'due_on' => $run->due_on,
                    'status' => FinancialRecord::STATUS_DRAFT,
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'amount' => 0,
                    'amount_paid' => 0,
                    'overtime_hours' => 0,
                    'paid_on' => null,
                    'issued_at' => null,
                    'voided_at' => null,
                    'notes' => null,
                ]);
                $invoice->save();

                $invoice->items()->delete();

                foreach ($items as $item) {
                    $resolved = $amounts[$student->id][$item->id] ?? null;

                    if (! $resolved || $resolved['amount'] <= 0) {
                        continue;
                    }

                    $invoice->items()->create([
                        'fee_item_id' => $item->id,
                        'kind' => InvoiceItem::KIND_CHARGE,
                        'source' => $resolved['source'],
                        'description' => $item->name,
                        'category' => $item->category,
                        'quantity' => 1,
                        'unit_amount' => $resolved['amount'],
                        'total' => $resolved['amount'],
                        'reason' => $resolved['reason'],
                        'created_by' => $actor->id,
                    ]);
                }

                $this->invoices->recalculate($invoice);
                $created++;
            }

            return ['run' => $run->fresh(), 'created' => $created, 'skipped' => $skipped];
        });
    }

    public function publish(BillingRun $run, User $actor): BillingRun
    {
        if (! $run->isDraft()) {
            throw ValidationException::withMessages([
                'run' => __('finance.run_not_draft'),
            ]);
        }

        $published = DB::transaction(function () use ($run) {
            $invoices = $run->invoices()->with('student.parent')->get();

            if ($invoices->isEmpty()) {
                throw ValidationException::withMessages([
                    'run' => __('finance.run_has_no_invoices'),
                ]);
            }

            foreach ($invoices as $invoice) {
                $this->invoices->publish($invoice);
            }

            $run->update([
                'status' => BillingRun::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);

            return $run->fresh(['invoices.student.parent']);
        });

        ActivityLog::record('billing.published', $published, $published->billing_year.'-'.$published->billing_month, [
            'invoices' => $published->invoices->count(),
            'by' => $actor->id,
        ]);

        $this->notifyParents($published);

        return $published;
    }

    public function cancel(BillingRun $run, User $actor): BillingRun
    {
        if (! $run->isDraft()) {
            throw ValidationException::withMessages([
                'run' => __('finance.run_not_draft'),
            ]);
        }

        DB::transaction(function () use ($run) {
            $run->invoices()->where('status', FinancialRecord::STATUS_DRAFT)->delete();
            $run->update(['status' => BillingRun::STATUS_CANCELLED]);
        });

        ActivityLog::record('billing.cancelled', $run, $run->billing_year.'-'.$run->billing_month, [
            'by' => $actor->id,
        ]);

        return $run->fresh();
    }

    /** @param array<int, int> $invoiceIds */
    public function bulkAddItem(
        BillingRun $run,
        FeeItem $item,
        array $invoiceIds,
        User $actor,
        ?string $reason = null,
    ): int {
        $this->assertDraft($run);

        $invoices = $run->invoices()
            ->whereIn('id', $invoiceIds)
            ->where('status', FinancialRecord::STATUS_DRAFT)
            ->with('student')
            ->get();

        $count = 0;

        DB::transaction(function () use ($invoices, $item, $run, $actor, $reason, &$count) {
            foreach ($invoices as $invoice) {
                $student = $invoice->student;

                if (! $student) {
                    continue;
                }

                $resolved = $this->pricing->amountFor($item, $student, Carbon::parse($run->due_on));

                if ($resolved['amount'] <= 0) {
                    continue;
                }

                $invoice->items()->create([
                    'fee_item_id' => $item->id,
                    'kind' => InvoiceItem::KIND_CHARGE,
                    'source' => $resolved['source'],
                    'description' => $item->name,
                    'category' => $item->category,
                    'quantity' => 1,
                    'unit_amount' => $resolved['amount'],
                    'total' => $resolved['amount'],
                    'reason' => $reason ?: $resolved['reason'],
                    'created_by' => $actor->id,
                ]);

                $this->invoices->recalculate($invoice);
                $count++;
            }
        });

        ActivityLog::record('billing.items_added', $run, $item->name, [
            'invoices' => $count,
            'by' => $actor->id,
        ]);

        return $count;
    }

    /** @param array<int, int> $invoiceIds */
    public function bulkRemoveItem(
        BillingRun $run,
        FeeItem $item,
        array $invoiceIds,
        User $actor,
    ): int {
        $this->assertDraft($run);

        $invoices = $run->invoices()
            ->whereIn('id', $invoiceIds)
            ->where('status', FinancialRecord::STATUS_DRAFT)
            ->get();

        $count = 0;

        DB::transaction(function () use ($invoices, $item, &$count) {
            foreach ($invoices as $invoice) {
                $deleted = $invoice->items()->where('fee_item_id', $item->id)->delete();

                if ($deleted > 0) {
                    $this->invoices->recalculate($invoice);
                    $count++;
                }
            }
        });

        ActivityLog::record('billing.items_removed', $run, $item->name, [
            'invoices' => $count,
            'by' => $actor->id,
        ]);

        return $count;
    }

    public function removeDraftInvoice(BillingRun $run, FinancialRecord $invoice, User $actor): void
    {
        $this->assertDraft($run);
        abort_unless($invoice->billing_run_id === $run->id && $invoice->isDraft(), 403);

        ActivityLog::record('billing.invoice_removed', $invoice, $invoice->invoice_no, [
            'by' => $actor->id,
        ]);

        $invoice->items()->delete();
        $invoice->forceDelete();
    }

    private function assertDraft(BillingRun $run): void
    {
        if (! $run->isDraft()) {
            throw ValidationException::withMessages([
                'run' => __('finance.run_not_draft'),
            ]);
        }
    }

    private function notifyParents(BillingRun $run): void
    {
        $groups = [];

        foreach ($run->invoices as $invoice) {
            $parentId = $invoice->student?->parent_id;

            if ($parentId) {
                $groups[$parentId][] = $invoice;
            }
        }

        foreach ($groups as $invoices) {
            $parent = $invoices[0]->student?->parent;

            if (! $parent) {
                continue;
            }

            Notification::send($parent, new InvoicesPublishedNotification(
                collect($invoices),
                $run,
            ));
        }
    }
}
