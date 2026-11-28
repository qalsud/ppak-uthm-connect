<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\FeeItem;
use App\Models\FeeSetting;
use App\Models\FinancialRecord;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Student;
use App\Notifications\FeeRecordAddedNotification;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PaymentService;
use App\Services\Finance\PricingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(
        private InvoiceService $invoices,
        private PricingService $pricing,
        private PaymentService $payments,
    ) {}

    public function index(Request $request): Response
    {
        $year = (int) $request->query('year', now()->year);
        $month = $request->query('month');
        $month = is_numeric($month) ? max(1, min(12, (int) $month)) : null;

        $query = FinancialRecord::query()
            ->with('student:id,name,class')
            ->withCount('items')
            ->where('billing_year', $year)
            ->forActiveCentre();

        if ($month) {
            $query->where('billing_month', $month);
        }

        if ($request->filled('class')) {
            $query->whereHas('student', fn ($student) => $student->where('class', $request->string('class')));
        }

        if (in_array($request->query('status'), [
            FinancialRecord::STATUS_DRAFT,
            FinancialRecord::STATUS_UNPAID,
            FinancialRecord::STATUS_PARTIAL,
            FinancialRecord::STATUS_PAID,
            FinancialRecord::STATUS_VOID,
        ], true)) {
            $query->where('status', $request->query('status'));
        }

        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $query->whereHas('student', fn ($student) => $student->whereLike('name', "%{$search}%"));
        }

        $records = $query
            ->orderByDesc('billing_month')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $records->getCollection()->transform(function (FinancialRecord $record) {
            $record->setAttribute('overdue', $record->isOverdue());

            return $record;
        });

        $base = FinancialRecord::query()
            ->where('billing_year', $year)
            ->forActiveCentre()
            ->when($month, fn ($q) => $q->where('billing_month', $month))
            ->when($request->filled('class'), fn ($q) => $q->whereHas('student', fn ($student) => $student->where('class', $request->string('class'))))
            ->whereNotIn('status', [FinancialRecord::STATUS_DRAFT, FinancialRecord::STATUS_VOID]);

        return Inertia::render('Admin/Payments', [
            'records' => $records,
            'monthOptions' => $this->monthOptions(),
            'classes' => Student::classKeys(),
            'students' => Student::query()->active()->forActiveCentre()->orderBy('name')->get(['id', 'name', 'class']),
            'feeItems' => FeeItem::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'default_amount', 'category']),
            'summary' => [
                'billed' => (float) (clone $base)->sum('amount'),
                'collected' => (float) (clone $base)->sum('amount_paid'),
                'outstanding' => (float) (clone $base)->sum(DB::raw('amount - amount_paid')),
                'overdue_count' => (clone $base)->outstanding()->whereDate('due_on', '<', today())->count(),
                'invoice_count' => (clone $base)->count(),
            ],
            'filters' => [
                'year' => $year,
                'month' => $month,
                'class' => $request->string('class'),
                'status' => $request->query('status', ''),
                'search' => $search,
            ],
            'years' => range(now()->year - 3, now()->year + 1),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'billing_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'billing_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'month' => ['nullable', Rule::in(self::monthNames())],
            'fee_item_id' => ['nullable', 'integer', 'exists:fee_items,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'due_on' => ['nullable', 'date'],
        ]);

        $year = (int) ($data['billing_year'] ?? now()->year);
        $month = $this->resolveMonth($data);

        if (! $month) {
            throw ValidationException::withMessages(['billing_month' => __('validation.required', ['attribute' => 'month'])]);
        }

        $student = Student::with('parent')->findOrFail($data['student_id']);
        $dueOn = $data['due_on'] ?? $this->dueDateFor($year, $month);

        $existing = FinancialRecord::withTrashed()
            ->where('student_id', $student->id)
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->first();

        if ($existing && ! $existing->trashed()) {
            return back()->with('error', __('approval.duplicate_payment'));
        }

        $items = $this->itemsForManualInvoice($student, $data, $dueOn);

        $attributes = [
            'student_id' => $student->id,
            'billing_year' => $year,
            'billing_month' => $month,
            'due_on' => $dueOn,
            'overtime_hours' => $data['overtime_hours'] ?? 0,
            'status' => FinancialRecord::STATUS_UNPAID,
        ];

        if ($existing) {
            $existing->restore();
            $existing->items()->delete();
            $existing->update([
                ...$attributes,
                'amount' => 0,
                'subtotal' => 0,
                'discount_total' => 0,
                'amount_paid' => 0,
                'paid_on' => null,
                'voided_at' => null,
                'issued_at' => now(),
                'notes' => null,
            ]);
            foreach ($items as $item) {
                $this->invoices->addItem($existing, $item, $request->user());
            }
            $record = $this->invoices->recalculate($existing);
        } else {
            $record = $this->invoices->createInvoice($attributes, $items, $request->user());
        }

        if ($student->parent) {
            Notification::send($student->parent, new FeeRecordAddedNotification($record));
        }

        ActivityLog::record('payment.created', $record, $student->name.' · '.$record->month, [
            'amount' => $record->amount,
            'year' => $year,
        ]);

        return back()->with('success', __('approval.payment_created'));
    }

    /**
     * Legacy quick generation. The new billing-run wizard is the preferred
     * flow, but this keeps the old one-click button working and preserves its
     * exact behaviour (monthly rate + no item selection).
     */
    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['nullable', Rule::in(self::monthNames())],
            'billing_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'billing_month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) ($data['billing_year'] ?? now()->year);
        $month = $this->resolveMonth($data) ?: (int) now()->month;

        $students = Student::query()->active()->forActiveCentre()->with('parent')->get();
        $feeItem = FeeItem::query()->active()->where('is_recurring', true)->orderBy('sort_order')->first();
        $created = 0;

        foreach ($students as $student) {
            $existing = FinancialRecord::withTrashed()
                ->where('student_id', $student->id)
                ->where('billing_year', $year)
                ->where('billing_month', $month)
                ->first();

            if ($existing && ! $existing->trashed()) {
                continue;
            }

            $fee = FeeSetting::current($student->centre_id);
            $amount = (float) $fee->monthly_fee;

            $item = [
                'fee_item_id' => $feeItem?->id,
                'kind' => 'charge',
                'source' => 'catalogue',
                'description' => $data['description'] ?? ($feeItem ? $feeItem->name : __('monthly_fee')),
                'category' => $feeItem ? $feeItem->category : 'tuition',
                'quantity' => 1,
                'unit_amount' => $amount,
            ];

            if ($existing) {
                $existing->restore();
                $existing->items()->delete();
                $existing->update([
                    'billing_year' => $year,
                    'billing_month' => $month,
                    'month' => $this->invoices->monthName($month),
                    'due_on' => $this->dueDateFor($year, $month),
                    'amount' => 0,
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'amount_paid' => 0,
                    'overtime_hours' => 0,
                    'status' => FinancialRecord::STATUS_UNPAID,
                    'paid_on' => null,
                    'issued_at' => now(),
                    'voided_at' => null,
                ]);
                $this->invoices->addItem($existing, $item, $request->user());
                $record = $this->invoices->recalculate($existing);
            } else {
                $record = $this->invoices->createInvoice([
                    'student_id' => $student->id,
                    'billing_year' => $year,
                    'billing_month' => $month,
                    'due_on' => $this->dueDateFor($year, $month),
                    'status' => FinancialRecord::STATUS_UNPAID,
                ], [$item], $request->user());
            }

            if ($student->parent) {
                Notification::send($student->parent, new FeeRecordAddedNotification($record));
            }

            $created++;
        }

        ActivityLog::record('payment.generated', null, $this->invoices->monthName($month), [
            'created' => $created,
            'year' => $year,
        ]);

        return back()->with('success', $created > 0
            ? __('approval.fees_generated', ['count' => $created, 'month' => $this->invoices->monthName($month)])
            : __('approval.fees_generated_none', ['month' => $this->invoices->monthName($month)]));
    }

    public function show(FinancialRecord $record): Response
    {
        abort_unless($record->student !== null, 404);

        $record->load([
            'student:id,name,class,centre_id,parent_id',
            'student.parent:id,name,email',
            'items.feeItem:id,name',
            'allocations.payment:id,payment_no,method,status,paid_at,reference',
            'billingRun:id,billing_year,billing_month,status',
        ]);

        return Inertia::render('Admin/Invoice', [
            'invoice' => [
                'id' => $record->id,
                'invoice_no' => $record->invoice_no,
                'billing_year' => $record->billing_year,
                'billing_month' => $record->billing_month,
                'month' => $record->month,
                'due_on' => $record->due_on?->toDateString(),
                'status' => $record->status,
                'subtotal' => (float) $record->subtotal,
                'discount_total' => (float) $record->discount_total,
                'amount' => (float) $record->amount,
                'amount_paid' => (float) $record->amount_paid,
                'balance' => $record->balance,
                'overtime_hours' => (float) $record->overtime_hours,
                'issued_at' => $record->issued_at?->toIso8601String(),
                'paid_on' => $record->paid_on?->toDateString(),
                'notes' => $record->notes,
                'student' => [
                    'id' => $record->student?->id,
                    'name' => $record->student?->name,
                    'class' => $record->student?->class,
                    'parent' => $record->student?->parent ? [
                        'id' => $record->student->parent->id,
                        'name' => $record->student->parent->name,
                        'email' => $record->student->parent->email,
                    ] : null,
                ],
                'items' => $record->items->map(fn ($item) => [
                    'id' => $item->id,
                    'fee_item_id' => $item->fee_item_id,
                    'kind' => $item->kind,
                    'source' => $item->source,
                    'description' => $item->description,
                    'category' => $item->category,
                    'quantity' => (float) $item->quantity,
                    'unit_amount' => (float) $item->unit_amount,
                    'total' => (float) $item->total,
                    'reason' => $item->reason,
                ]),
                'payments' => $record->allocations->map(fn ($allocation) => [
                    'payment_id' => $allocation->payment_id,
                    'payment_no' => $allocation->payment?->payment_no,
                    'method' => $allocation->payment?->method,
                    'status' => $allocation->payment?->status,
                    'paid_at' => $allocation->payment?->paid_at?->toIso8601String(),
                    'reference' => $allocation->payment?->reference,
                    'amount' => (float) $allocation->amount,
                    'refunded_amount' => (float) $allocation->refunded_amount,
                ]),
            ],
            'feeItems' => FeeItem::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'default_amount', 'category']),
            'paymentMethods' => config('finance.payment_methods'),
            'credits' => $record->student?->parent
                ? $this->payments->availableCreditFor($record->student->parent)->map(fn (array $row) => [
                    'payment_id' => $row['payment']->id,
                    'payment_no' => $row['payment']->payment_no,
                    'available' => $row['available'],
                ])->values()
                : collect(),
        ]);
    }

    public function update(Request $request, FinancialRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'billing_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'billing_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'month' => ['nullable', Rule::in(self::monthNames())],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'due_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $year = (int) ($data['billing_year'] ?? $record->billing_year ?? now()->year);
        $month = $this->resolveMonth($data) ?? $record->billing_month ?? (int) now()->month;

        $duplicate = FinancialRecord::withTrashed()
            ->where('student_id', $record->student_id)
            ->where('billing_year', $year)
            ->where('billing_month', $month)
            ->whereKeyNot($record->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'billing_month' => __('finance.duplicate_invoice_period'),
            ]);
        }

        $record->update([
            'billing_year' => $year,
            'billing_month' => $month,
            'month' => $this->invoices->monthName($month),
            'overtime_hours' => $data['overtime_hours'] ?? $record->overtime_hours,
            'due_on' => $data['due_on'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        if (isset($data['amount'])) {
            $this->syncTotalAdjustment($record, (float) $data['amount'], $request->user());
        }

        $this->invoices->recalculate($record);

        ActivityLog::record('payment.updated', $record, $record->student?->name.' · '.$record->month, $data);

        return back()->with('success', __('approval.updated'));
    }

    public function updateStatus(Request $request, FinancialRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([FinancialRecord::STATUS_PAID, FinancialRecord::STATUS_UNPAID])],
        ]);

        if ($data['status'] === FinancialRecord::STATUS_PAID) {
            if ($record->balance > 0 && $record->student?->parent) {
                $this->payments->recordManual($request->user(), [
                    'user_id' => $record->student->parent_id,
                    'amount' => $record->balance,
                    'method' => 'other',
                    'reference' => __('finance.admin_status_change'),
                    'paid_at' => now(),
                    'notes' => __('finance.admin_status_change'),
                ], [$record->id]);
            } else {
                $record->update([
                    'status' => FinancialRecord::STATUS_PAID,
                    'amount_paid' => $record->amount,
                    'paid_on' => now(),
                    'ReceiptGenerated' => true,
                ]);
            }
        } else {
            if ($record->amount_paid > 0) {
                throw ValidationException::withMessages([
                    'status' => __('finance.use_refund_instead'),
                ]);
            }

            $record->update([
                'status' => FinancialRecord::STATUS_UNPAID,
                'paid_on' => null,
                'ReceiptGenerated' => false,
            ]);
        }

        ActivityLog::record('payment.status', $record, $record->student?->name.' · '.$data['status']);

        return back()->with('success', __('approval.updated'));
    }

    public function destroy(Request $request, FinancialRecord $record): RedirectResponse
    {
        if ($record->amount_paid > 0) {
            throw ValidationException::withMessages([
                'record' => __('finance.cannot_delete_paid_invoice'),
            ]);
        }

        ActivityLog::record('payment.deleted', null, $record->student?->name.' · '.$record->month);

        $record->delete();

        return back()->with('success', __('approval.deleted'));
    }

    public function addItem(Request $request, FinancialRecord $record): RedirectResponse
    {
        $data = $this->validatedItem($request, $record);

        $this->invoices->addItem($record, $data, $request->user());

        return back()->with('success', __('approval.created'));
    }

    public function applyCredit(Request $request, FinancialRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer', 'exists:payments,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
        ]);

        $record->loadMissing('student.parent');
        $payment = Payment::query()->findOrFail($data['payment_id']);

        abort_unless(
            $record->student?->parent_id && $payment->user_id === $record->student->parent_id,
            403,
        );

        $this->payments->applyCredit($payment, $record, (float) $data['amount'], $request->user());

        return back()->with('success', __('finance.credit_applied'));
    }

    public function prorate(Request $request, FinancialRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'monthly_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $this->invoices->addProratedItem(
            $record,
            (float) $data['monthly_amount'],
            $data['from'],
            $data['to'],
            $request->user(),
        );

        return back()->with('success', __('approval.created'));
    }

    public function updateItem(Request $request, FinancialRecord $record, InvoiceItem $item): RedirectResponse
    {
        abort_unless($item->financial_record_id === $record->id, 404);

        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'unit_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->invoices->updateItem($item, $data, $request->user());

        return back()->with('success', __('approval.updated'));
    }

    public function removeItem(Request $request, FinancialRecord $record, InvoiceItem $item): RedirectResponse
    {
        abort_unless($item->financial_record_id === $record->id, 404);

        $this->invoices->removeItem($item, $request->user());

        return back()->with('success', __('approval.deleted'));
    }

    public function void(Request $request, FinancialRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->invoices->void($record, $request->user(), $data['reason'] ?? null);

        return back()->with('success', __('finance.invoice_voided'));
    }

    public function receipt(FinancialRecord $record)
    {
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

    /** @return array<int, array{value: int, label: string}> */
    private function monthOptions(): array
    {
        return collect(range(1, 12))
            ->map(fn (int $month) => ['value' => $month, 'label' => $this->invoices->monthName($month)])
            ->all();
    }

    /** @return array<int, string> */
    private static function monthNames(): array
    {
        return collect(range(1, 12))
            ->map(fn (int $month) => Carbon::create(null, $month, 1)->format('F'))
            ->all();
    }

    /** @param array<string, mixed> $data */
    private function resolveMonth(array $data): ?int
    {
        if (! empty($data['billing_month'])) {
            return (int) $data['billing_month'];
        }

        if (! empty($data['month'])) {
            return (int) Carbon::parse('1 '.$data['month'])->month;
        }

        return null;
    }

    private function dueDateFor(int $year, int $month): string
    {
        $day = (int) setting('fees.due_day', 7);

        return Carbon::create($year, $month, min($day, 28))->toDateString();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function itemsForManualInvoice(Student $student, array $data, string $dueOn): array
    {
        $items = [];
        $feeItem = ! empty($data['fee_item_id'])
            ? FeeItem::query()->whereKey($data['fee_item_id'])->first()
            : null;

        if ($feeItem) {
            $resolved = $this->pricing->amountFor($feeItem, $student, Carbon::parse($dueOn));

            $items[] = [
                'fee_item_id' => $feeItem->id,
                'kind' => 'charge',
                'source' => 'catalogue',
                'description' => $data['description'] ?? $feeItem->name,
                'category' => $feeItem->category,
                'quantity' => 1,
                'unit_amount' => $resolved['amount'],
            ];
        } elseif (empty($data['amount'])) {
            $fee = FeeSetting::current($student->centre_id);

            $items[] = [
                'kind' => 'charge',
                'source' => 'catalogue',
                'description' => __('monthly_fee'),
                'category' => 'tuition',
                'quantity' => 1,
                'unit_amount' => (float) $fee->monthly_fee,
            ];
        }

        $hours = (float) ($data['overtime_hours'] ?? 0);

        if ($hours > 0) {
            $rate = (float) FeeSetting::current($student->centre_id)->overtime_rate;

            $items[] = [
                'kind' => 'charge',
                'source' => 'custom',
                'description' => __('finance.overtime_item'),
                'category' => 'other',
                'quantity' => $hours,
                'unit_amount' => $rate,
            ];
        }

        if (array_key_exists('amount', $data) && $data['amount'] !== null) {
            $items = [[
                'kind' => 'charge',
                'source' => 'custom',
                'description' => $data['description'] ?? __('finance.custom_item'),
                'category' => 'other',
                'quantity' => 1,
                'unit_amount' => (float) $data['amount'],
            ]];
        }

        if ($items === []) {
            $items[] = [
                'kind' => 'charge',
                'source' => 'custom',
                'description' => __('finance.custom_item'),
                'category' => 'other',
                'quantity' => 1,
                'unit_amount' => 0,
            ];
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function validatedItem(Request $request, FinancialRecord $record): array
    {
        $data = $request->validate([
            'fee_item_id' => ['nullable', 'integer', 'exists:fee_items,id'],
            'kind' => ['required', Rule::in([InvoiceItem::KIND_CHARGE, InvoiceItem::KIND_DISCOUNT])],
            'description' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:50'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'unit_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $feeItem = ! empty($data['fee_item_id'])
            ? FeeItem::query()->whereKey($data['fee_item_id'])->first()
            : null;

        $unit = $data['unit_amount'] ?? null;

        if ($feeItem && $unit === null) {
            $record->loadMissing('student');
            $student = $record->student;

            if (! $student) {
                throw ValidationException::withMessages(['student_id' => __('validation.required', ['attribute' => 'student'])]);
            }

            $resolved = $this->pricing->amountFor($feeItem, $student, Carbon::parse($record->due_on ?? now()));
            $unit = $resolved['amount'];
        }

        if ($unit === null) {
            throw ValidationException::withMessages([
                'unit_amount' => __('validation.required', ['attribute' => 'unit amount']),
            ]);
        }

        return [
            ...$data,
            'fee_item_id' => $feeItem?->id,
            'unit_amount' => $unit,
            'source' => $feeItem ? 'catalogue' : 'custom',
        ];
    }

    private function syncTotalAdjustment(FinancialRecord $record, float $target, $actor): void
    {
        $current = (float) $record->items()->get()->sum(fn ($item) => $item->signedTotal());
        $difference = round($target - $current, 2);

        if (abs($difference) < 0.005) {
            return;
        }

        $this->invoices->addItem($record, [
            'kind' => $difference > 0 ? 'charge' : 'discount',
            'source' => 'custom',
            'description' => __('finance.adjustment'),
            'quantity' => 1,
            'unit_amount' => abs($difference),
            'reason' => __('finance.adjustment_reason'),
        ], $actor);
    }
}
