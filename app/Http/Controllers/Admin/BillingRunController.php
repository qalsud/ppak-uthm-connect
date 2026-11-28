<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BillingRun;
use App\Models\Centre;
use App\Models\FeeItem;
use App\Models\FinancialRecord;
use App\Models\InvoiceItem;
use App\Models\Student;
use App\Services\Finance\BillingRunService;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PricingService;
use App\Support\Lists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BillingRunController extends Controller
{
    public function __construct(
        private BillingRunService $runs,
        private InvoiceService $invoices,
        private PricingService $pricing,
    ) {}

    public function index(Request $request): Response
    {
        $year = (int) $request->query('year', now()->year);
        $status = $request->query('status');

        $runs = BillingRun::query()
            ->with(['creator:id,name', 'centre:id,name,short_name'])
            ->withCount('invoices')
            ->when($year, fn ($query) => $query->where('billing_year', $year))
            ->when(in_array($status, [BillingRun::STATUS_DRAFT, BillingRun::STATUS_PUBLISHED, BillingRun::STATUS_CANCELLED], true),
                fn ($query) => $query->where('status', $status))
            ->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (BillingRun $run) => [
                'id' => $run->id,
                'billing_year' => $run->billing_year,
                'billing_month' => $run->billing_month,
                'month' => $this->invoices->monthName($run->billing_month),
                'due_on' => $run->due_on?->toDateString(),
                'status' => $run->status,
                'centre' => $this->centreLabel($run),
                'class' => $run->class,
                'creator' => $run->creator?->name,
                'invoices_count' => $run->invoices_count,
                'published_at' => $run->published_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/BillingRuns', [
            'runs' => $runs,
            'feeItems' => FeeItem::query()->active()->orderBy('sort_order')->orderBy('name')->get(),
            'centres' => Centre::active()->orderBy('sort')->get(['id', 'name', 'short_name']),
            'classes' => Student::classKeys(),
            'filters' => ['year' => $year, 'status' => $status ?? ''],
            'years' => range(now()->year - 3, now()->year + 1),
            'defaults' => [
                'billing_year' => now()->year,
                'billing_month' => now()->month,
                'due_on' => $this->defaultDueDate(now()->year, now()->month),
                'due_day' => (int) setting('fees.due_day', 7),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'billing_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'billing_month' => ['required', 'integer', 'min:1', 'max:12'],
            'due_on' => ['required', 'date'],
            'centre_id' => ['nullable', 'integer', 'exists:centres,id'],
            'class' => ['nullable', Rule::in(Lists::keys('class'))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'fee_item_ids' => ['required', 'array', 'min:1'],
            'fee_item_ids.*' => ['integer', 'exists:fee_items,id'],
        ]);

        $result = $this->runs->create($request->user(), $data, $data['fee_item_ids']);

        return redirect()
            ->route('admin.billing-runs.show', $result['run'])
            ->with('success', __('finance.billing_run_created', [
                'created' => $result['created'],
                'skipped' => $result['skipped'],
            ]));
    }

    public function show(BillingRun $run): Response
    {
        $run->load([
            'creator:id,name',
            'centre:id,name,short_name',
            'invoices' => fn ($query) => $query->with(['student:id,name,class,centre_id', 'items.feeItem:id,name'])->orderBy('id'),
        ]);

        return Inertia::render('Admin/BillingRun', [
            'run' => [
                'id' => $run->id,
                'billing_year' => $run->billing_year,
                'billing_month' => $run->billing_month,
                'month' => $this->invoices->monthName($run->billing_month),
                'due_on' => $run->due_on?->toDateString(),
                'status' => $run->status,
                'class' => $run->class,
                'centre' => $this->centreLabel($run),
                'creator' => $run->creator?->name,
                'notes' => $run->notes,
                'published_at' => $run->published_at?->toIso8601String(),
                'invoices' => $run->invoices->map(fn (FinancialRecord $invoice) => [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'student' => [
                        'id' => $invoice->student?->id,
                        'name' => $invoice->student?->name,
                        'class' => $invoice->student?->class,
                    ],
                    'status' => $invoice->status,
                    'amount' => (float) $invoice->amount,
                    'balance' => $invoice->balance,
                    'items' => $invoice->items->map(fn (InvoiceItem $item) => [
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
                ]),
            ],
            'feeItems' => FeeItem::query()->active()->orderBy('sort_order')->orderBy('name')->get(),
            'summary' => [
                'invoices' => $run->invoices->count(),
                'total' => round((float) $run->invoices->sum('amount'), 2),
            ],
        ]);
    }

    public function publish(Request $request, BillingRun $run): RedirectResponse
    {
        $this->runs->publish($run, $request->user());

        return back()->with('success', __('finance.run_published'));
    }

    public function cancel(Request $request, BillingRun $run): RedirectResponse
    {
        $this->runs->cancel($run, $request->user());

        return redirect()->route('admin.billing-runs.index')->with('success', __('finance.run_cancelled'));
    }

    public function addItem(Request $request, BillingRun $run, FinancialRecord $invoice): RedirectResponse
    {
        $this->assertDraftInvoice($run, $invoice);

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
            $invoice->loadMissing('student');
            $student = $invoice->student;

            abort_if($student === null, 404);

            $resolved = $this->pricing->amountFor($feeItem, $student, Carbon::parse($run->due_on));
            $unit = $resolved['amount'];
        }

        if ($unit === null) {
            throw ValidationException::withMessages([
                'unit_amount' => __('validation.required', ['attribute' => 'unit amount']),
            ]);
        }

        $this->invoices->addItem($invoice, [
            ...$data,
            'fee_item_id' => $feeItem?->id,
            'unit_amount' => $unit,
            'source' => $feeItem ? 'catalogue' : 'custom',
        ], $request->user());

        return back()->with('success', __('approval.created'));
    }

    public function updateItem(
        Request $request,
        BillingRun $run,
        FinancialRecord $invoice,
        InvoiceItem $item,
    ): RedirectResponse {
        $this->assertDraftInvoice($run, $invoice);
        abort_unless($item->financial_record_id === $invoice->id, 404);

        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'unit_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->invoices->updateItem($item, $data, $request->user());

        return back()->with('success', __('approval.updated'));
    }

    public function removeItem(
        Request $request,
        BillingRun $run,
        FinancialRecord $invoice,
        InvoiceItem $item,
    ): RedirectResponse {
        $this->assertDraftInvoice($run, $invoice);
        abort_unless($item->financial_record_id === $invoice->id, 404);

        $this->invoices->removeItem($item, $request->user());

        return back()->with('success', __('approval.deleted'));
    }

    public function bulkItems(Request $request, BillingRun $run): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'remove'])],
            'fee_item_id' => ['required', 'integer', 'exists:fee_items,id'],
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['integer'],
        ]);

        $item = FeeItem::findOrFail($data['fee_item_id']);

        $count = $data['action'] === 'add'
            ? $this->runs->bulkAddItem($run, $item, $data['invoice_ids'], $request->user())
            : $this->runs->bulkRemoveItem($run, $item, $data['invoice_ids'], $request->user());

        return back()->with('success', __('finance.bulk_items_updated', ['count' => $count]));
    }

    public function removeInvoice(Request $request, BillingRun $run, FinancialRecord $invoice): RedirectResponse
    {
        $this->runs->removeDraftInvoice($run, $invoice, $request->user());

        return back()->with('success', __('approval.deleted'));
    }

    private function assertDraftInvoice(BillingRun $run, FinancialRecord $invoice): void
    {
        if (! $run->isDraft()) {
            throw ValidationException::withMessages(['run' => __('finance.run_not_draft')]);
        }

        abort_unless($invoice->billing_run_id === $run->id && $invoice->isDraft(), 404);
    }

    private function defaultDueDate(int $year, int $month): string
    {
        $day = (int) setting('fees.due_day', 7);

        return Carbon::create($year, $month, min($day, 28))->toDateString();
    }

    private function centreLabel(BillingRun $run): ?string
    {
        $centre = $run->centre;

        return $centre ? ($centre->short_name ?? $centre->name) : null;
    }
}
