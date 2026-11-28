<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Centre;
use App\Models\FeeItem;
use App\Models\FeeItemRate;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Support\Lists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FeeItemController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/FeeItems', [
            'items' => FeeItem::query()
                ->with(['rates.centre:id,name,short_name'])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'overrides' => StudentFeeOverride::query()
                ->with(['student:id,name,class', 'feeItem:id,name'])
                ->orderByDesc('id')
                ->limit(200)
                ->get(),
            'centres' => Centre::active()->orderBy('sort')->get(['id', 'name', 'short_name']),
            'classes' => Student::classKeys(),
            'students' => Student::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'class', 'centre_id']),
            'categories' => config('finance.fee_categories'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedItem($request);

        $item = FeeItem::create($data);

        ActivityLog::record('fee_item.created', $item, $item->name, $data);

        return back()->with('success', __('approval.created'));
    }

    public function update(Request $request, FeeItem $feeItem): RedirectResponse
    {
        $data = $this->validatedItem($request);

        $feeItem->update($data);

        ActivityLog::record('fee_item.updated', $feeItem, $feeItem->name, $data);

        return back()->with('success', __('approval.updated'));
    }

    public function destroy(FeeItem $feeItem): RedirectResponse
    {
        $feeItem->update(['is_active' => false]);

        ActivityLog::record('fee_item.deactivated', $feeItem, $feeItem->name);

        return back()->with('success', __('approval.updated'));
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $data = $this->validatedRate($request);

        FeeItemRate::create($data);

        ActivityLog::record('fee_item.rate_created', null, null, $data);

        return back()->with('success', __('approval.created'));
    }

    public function updateRate(Request $request, FeeItemRate $rate): RedirectResponse
    {
        $data = $this->validatedRate($request);

        $rate->update($data);

        ActivityLog::record('fee_item.rate_updated', $rate, null, $data);

        return back()->with('success', __('approval.updated'));
    }

    public function destroyRate(FeeItemRate $rate): RedirectResponse
    {
        $rate->update(['is_active' => false]);

        ActivityLog::record('fee_item.rate_deactivated', $rate, null);

        return back()->with('success', __('approval.updated'));
    }

    public function storeOverride(Request $request): RedirectResponse
    {
        $data = $this->validatedOverride($request);

        StudentFeeOverride::create([...$data, 'created_by' => $request->user()->id]);

        ActivityLog::record('fee_item.override_created', null, null, $data);

        return back()->with('success', __('approval.created'));
    }

    public function updateOverride(Request $request, StudentFeeOverride $override): RedirectResponse
    {
        $data = $this->validatedOverride($request);

        $override->update($data);

        ActivityLog::record('fee_item.override_updated', $override, null, $data);

        return back()->with('success', __('approval.updated'));
    }

    public function destroyOverride(StudentFeeOverride $override): RedirectResponse
    {
        $override->update(['is_active' => false]);

        ActivityLog::record('fee_item.override_deactivated', $override, null);

        return back()->with('success', __('approval.updated'));
    }

    /** @return array<string, mixed> */
    private function validatedItem(Request $request): array
    {
        $item = $request->route('feeItem');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('fee_items', 'code')->ignore($item?->id)],
            'category' => ['required', Rule::in(array_keys(config('finance.fee_categories')))],
            'default_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'is_recurring' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['is_recurring'] = (bool) ($data['is_recurring'] ?? true);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    /** @return array<string, mixed> */
    private function validatedRate(Request $request): array
    {
        return $request->validate([
            'fee_item_id' => ['required', 'integer', 'exists:fee_items,id'],
            'centre_id' => ['nullable', 'integer', 'exists:centres,id'],
            'class' => ['nullable', Rule::in(Lists::keys('class'))],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedOverride(Request $request): array
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'fee_item_id' => ['required', 'integer', 'exists:fee_items,id'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:100000', 'required_without:discount_percent'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'required_without:amount'],
            'reason' => ['nullable', 'string', 'max:255'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (empty($data['amount']) && empty($data['discount_percent'])) {
            throw ValidationException::withMessages([
                'amount' => __('finance.amount_must_be_positive'),
            ]);
        }

        return $data;
    }
}
