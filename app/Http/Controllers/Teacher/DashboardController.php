<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\DailyActivity;
use App\Models\Memo;
use App\Models\Student;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $today = today()->toDateString();

        $assigned = auth()->user()->assignedClass();

        $students = Student::query()
            ->active()
            ->visibleTo(auth()->user())
            ->orderBy('name')
            ->get(['id', 'name', 'class']);

        $studentIds = $students->pluck('id');

        $todayActivities = DailyActivity::query()
            ->where('date', $today)
            ->where('teacher_id', auth()->id())
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->flip();

        $students->transform(function (Student $student) use ($todayActivities) {
            $student->activity_logged = $todayActivities->has($student->id);

            return $student;
        });

        $attendance = Attendance::todayFor($students->pluck('id'));
        $students->each(function (Student $student) use ($attendance) {
            $student->attendance = $attendance->get($student->id)?->summary() ?? Attendance::emptySummary();
        });

        $recentActivities = DailyActivity::query()
            ->where('teacher_id', auth()->id())
            ->whereIn('student_id', $studentIds)
            ->with('student:id,name,class')
            ->latest('date')
            ->latest('id')
            ->limit(3)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'date' => $a->date->format('d M Y'),
                'time' => $a->created_at?->format('H:i'),
                'student' => $a->student?->name ?? '—',
                'type' => 'activity',
            ]);

        return Inertia::render('Teacher/Dashboard', [
            'students' => $students,
            'today' => $today,
            'assignedClass' => $assigned,
            'activityCount' => $todayActivities->count(),
            'memoCount' => Memo::query()->visibleTo(auth()->user())->count(),
            'recentActivities' => $recentActivities,
        ]);
    }
}
