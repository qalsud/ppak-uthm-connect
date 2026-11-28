<?php

namespace App\Services\Finance;

use App\Models\FeeItem;
use App\Models\FeeItemRate;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves the price of a fee item for a child on a billing date.
 *
 * Precedence (most specific first):
 *   student override -> centre+class rate -> centre rate -> class rate -> default.
 */
class PricingService
{
    /**
     * @param  Collection<int, Student>  $students
     * @param  Collection<int, FeeItem>  $items
     * @return array<int, array<int, array{amount: float, source: string, reason: string|null}>>
     */
    public function amountsFor(Collection $students, Collection $items, Carbon $on): array
    {
        $itemIds = $items->pluck('id')->all();
        $studentIds = $students->pluck('id')->all();

        $rates = FeeItemRate::query()
            ->where('is_active', true)
            ->whereIn('fee_item_id', $itemIds)
            ->get()
            ->groupBy('fee_item_id');

        $overrides = StudentFeeOverride::query()
            ->activeFor($on->toDateString())
            ->whereIn('student_id', $studentIds)
            ->whereIn('fee_item_id', $itemIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->unique('fee_item_id')->keyBy('fee_item_id'));

        $out = [];

        foreach ($students as $student) {
            foreach ($items as $item) {
                $base = $this->baseAmount($item, $rates->get($item->id, collect()), $student);

                $override = $overrides->get($student->id)?->get($item->id);

                if ($override) {
                    if ($override->amount !== null) {
                        $out[$student->id][$item->id] = [
                            'amount' => round((float) $override->amount, 2),
                            'source' => 'override',
                            'reason' => $override->reason,
                        ];

                        continue;
                    }

                    if ($override->discount_percent !== null) {
                        $amount = $base * (1 - ((float) $override->discount_percent / 100));

                        $out[$student->id][$item->id] = [
                            'amount' => round(max(0, $amount), 2),
                            'source' => 'override',
                            'reason' => $override->reason,
                        ];

                        continue;
                    }
                }

                $out[$student->id][$item->id] = [
                    'amount' => round($base, 2),
                    'source' => 'catalogue',
                    'reason' => null,
                ];
            }
        }

        return $out;
    }

    /** @return array{amount: float, source: string, reason: string|null} */
    public function amountFor(FeeItem $item, Student $student, Carbon $on): array
    {
        $students = Student::query()->whereKey($student->id)->get();
        $items = FeeItem::query()->whereKey($item->id)->get();
        $amounts = $this->amountsFor($students, $items, $on);

        return $amounts[$student->id][$item->id];
    }

    /** @param Collection<int, FeeItemRate> $rates */
    private function baseAmount(FeeItem $item, Collection $rates, Student $student): float
    {
        $matching = $rates
            ->filter(fn (FeeItemRate $rate) => ($rate->centre_id === null || $rate->centre_id === $student->centre_id)
                && ($rate->class === null || $rate->class === $student->class))
            ->sortByDesc(fn (FeeItemRate $rate) => ($rate->centre_id !== null ? 2 : 0) + ($rate->class !== null ? 1 : 0))
            ->sortByDesc('id')
            ->first();

        return $matching ? (float) $matching->amount : (float) $item->default_amount;
    }
}
