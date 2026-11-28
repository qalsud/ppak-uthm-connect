<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\FinancialRecord;
use App\Models\Memo;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Support\ActiveCentre;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Respect the admin's centre switcher (null = all centres).
        $centreId = ActiveCentre::id();

        $year = (int) $request->query('year', now()->year);
        $year = max(now()->year - 5, min(now()->year + 1, $year));

        $lastMonth = now()->subMonthNoOverflow();

        $thisMonthIncome = (float) Payment::query()
            ->forActiveCentre()
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])
            ->whereYear('paid_at', now()->year)
            ->whereMonth('paid_at', now()->month)
            ->get()
            ->sum(fn (Payment $payment) => $payment->net_amount);

        $lastMonthIncome = (float) Payment::query()
            ->forActiveCentre()
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])
            ->whereYear('paid_at', $lastMonth->year)
            ->whereMonth('paid_at', $lastMonth->month)
            ->get()
            ->sum(fn (Payment $payment) => $payment->net_amount);

        $pendingParent = User::query()
            ->where('role', UserRole::Parent)
            ->where('status', AccountStatus::Pending)
            ->count();

        $pendingTeacher = User::query()
            ->where('role', UserRole::Teacher)
            ->where('status', AccountStatus::Pending)
            ->count();

        $stats = [
            'students' => Student::query()->inCentre($centreId)->count(),
            'teachers' => User::query()->where('role', UserRole::Teacher)->count(),
            'parents' => User::query()->where('role', UserRole::Parent)->where('status', AccountStatus::Active)->count(),
            'pending' => $pendingParent + $pendingTeacher,
            'memos' => Memo::query()
                ->when($centreId, fn ($q) => $q->where('centre_id', $centreId))
                ->count(),
            'monthly_income' => $thisMonthIncome,
        ];

        // Monthly income bars (Jan - Dec) from actual payments, net of refunds.
        $months = collect(range(1, 12))
            ->map(fn (int $month) => Carbon::create(null, $month, 1)->format('F'))
            ->all();

        $incomeByMonth = Payment::query()
            ->forActiveCentre()
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])
            ->whereYear('paid_at', $year)
            ->get()
            ->groupBy(fn (Payment $payment) => $payment->paid_at?->format('F'))
            ->map(fn ($rows) => (float) $rows->sum(fn (Payment $payment) => $payment->net_amount));

        $monthlyChart = array_map(
            fn ($month) => ['month' => substr($month, 0, 3), 'value' => round($incomeByMonth->get($month, 0), 2)],
            $months
        );

        // Derived from the live class list, so an admin-added class appears and
        // both centres count correctly (was hardcoded to 5tahun/6bintang).
        $classCounts = Student::query()
            ->active()
            ->inCentre($centreId)
            ->selectRaw('class, count(*) as aggregate')
            ->groupBy('class')
            ->pluck('aggregate', 'class');

        $classDistribution = collect(Lists::options('class'))
            ->map(fn ($label, $key) => [
                'label' => $label,
                'value' => (int) $classCounts->get($key, 0),
            ])
            ->values()
            ->all();

        $recentPayments = Payment::query()
            ->forActiveCentre()
            ->with(['student:id,name,class', 'user:id,name'])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'payment_no' => $payment->payment_no,
                'student' => data_get($payment->student, 'name') ?: data_get($payment->user, 'name') ?: '—',
                'amount' => (float) $payment->amount,
                'status' => $payment->status,
                'method' => $payment->method,
                'paid_at' => $payment->paid_at?->format('d M Y'),
            ]);

        // Actionable tiles: unpaid fees this month + children not yet checked in.
        $unpaidThisMonth = FinancialRecord::query()
            ->forActiveCentre()
            ->outstanding()
            ->where('billing_year', now()->year)
            ->where('billing_month', now()->month)
            ->get();

        $activeStudentIds = Student::query()->active()->inCentre($centreId)->pluck('id');

        $arrivedToday = Attendance::query()
            ->whereIn('student_id', $activeStudentIds)
            ->whereDate('date', today())
            ->whereNotNull('arrived_at')
            ->pluck('student_id');

        $tiles = [
            'unpaid_month' => now()->format('F'),
            'unpaid_month_number' => now()->month,
            'unpaid_count' => $unpaidThisMonth->count(),
            'unpaid_amount' => (float) $unpaidThisMonth->sum(fn (FinancialRecord $invoice) => $invoice->balance),
            'students_active' => $activeStudentIds->count(),
            'not_checked_in' => $activeStudentIds->diff($arrivedToday)->count(),
        ];

        $monthOverMonth = [
            'month' => now()->format('F'),
            'this_month' => $thisMonthIncome,
            'last_month' => $lastMonthIncome,
            'delta_pct' => $lastMonthIncome > 0
                ? round((($thisMonthIncome - $lastMonthIncome) / $lastMonthIncome) * 100, 1)
                : null,
        ];

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'monthlyChart' => $monthlyChart,
            'classDistribution' => $classDistribution,
            'recentPayments' => $recentPayments,
            'tiles' => $tiles,
            'monthOverMonth' => $monthOverMonth,
            'year' => $year,
            'years' => range(now()->year - 3, now()->year),
        ]);
    }
}
