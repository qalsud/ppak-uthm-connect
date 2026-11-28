<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Student;
use App\Services\Finance\FinanceReportService;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class FinanceReportController extends Controller
{
    public function __construct(private FinanceReportService $reports) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('Admin/FinanceReports', [
            'data' => $this->reports->data($filters),
            'centres' => Centre::active()->orderBy('sort')->get(['id', 'name', 'short_name']),
            'classes' => Student::classKeys(),
            'years' => range(now()->year - 4, now()->year + 1),
            'monthOptions' => collect(range(1, 12))->map(fn (int $month) => [
                'value' => $month,
                'label' => Carbon::create(null, $month, 1)->format('F'),
            ])->all(),
        ]);
    }

    public function export(Request $request, string $type)
    {
        abort_unless(in_array($type, ['class', 'aged'], true), 404);

        $rows = $this->reports->exportRows($type, $this->filters($request));

        return Csv::download(
            'finance-'.$type.'-'.now()->format('Ymd').'.csv',
            $rows['headers'],
            $rows['rows'],
        );
    }

    /** @return array{year:int, month:int|null, centre_id:int|null, class:string|null} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'centre_id' => ['nullable', 'integer', 'exists:centres,id'],
            'class' => ['nullable', 'string', 'max:50'],
        ]);

        return [
            'year' => (int) ($data['year'] ?? now()->year),
            'month' => isset($data['month']) ? (int) $data['month'] : null,
            'centre_id' => isset($data['centre_id']) ? (int) $data['centre_id'] : null,
            'class' => $data['class'] ?? null,
        ];
    }
}
