import { Link, usePage } from '@inertiajs/react';
import { CalendarCheck, FileText, History, Search, Users } from 'lucide-react';
import { useState } from 'react';

import AttendanceActions, { type AttendanceSummary } from '@/Components/attendance-actions';
import AttendanceStatusChip from '@/Components/attendance-status-chip';
import DateChip from '@/Components/date-chip';
import PageHeader from '@/Components/page-header';
import StatCard from '@/Components/stat-card';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { useI18n } from '@/lib/i18n';
import { useClassLabel as useClassLabelHook } from '@/lib/lists';
import { teacherBottomNav, teacherNav } from '@/lib/navigation';
import type { PageProps } from '@/types';
import AppShell from '@/Layouts/app-shell';

type Student = {
    id: number;
    name: string;
    class: string;
    activity_logged: boolean;
    attendance?: AttendanceSummary;
};

type Page = PageProps<{
    students: Student[];
    today: string;
    activityCount: number;
    memoCount: number;
    recentActivities: Array<{
        id: number;
        date: string;
        time: string | null;
        student: string;
        type: string;
    }>;
    assignedClass?: string | null;
}>;

export default function TeacherDashboard() {
    const { t } = useI18n();
    const classLabel = useClassLabelHook();
    const { props } = usePage<Page>();

    const students = props.students as Page['students'];
    const activityCount = (props.activityCount as number) ?? 0;
    const memoCount = (props.memoCount as number) ?? 0;
    const recentActivities = props.recentActivities as Page['recentActivities'];
    const assignedClass = props.assignedClass as string | null | undefined;

    // Progress already lives in the bottom bar; keep only the two shortcuts
    // that are not duplicated there.
    const actions = [
        {
            label: t('record_new'),
            href: '/teacher/activities',
            icon: CalendarCheck,
            tint: 'bg-sky-100 text-sky-600',
        },
        {
            label: t('memos'),
            href: '/teacher/memos',
            icon: FileText,
            tint: 'bg-emerald-100 text-emerald-700',
        },
    ];

    const [classFilter, setClassFilter] = useState('all');
    const [statusFilter, setStatusFilter] = useState('all');
    const [query, setQuery] = useState('');

    // Build the class filter from the real students instead of a hardcoded list.
    const classOptions = Array.from(new Set(students.map((student) => student.class)));

    const filteredStudents = students.filter((s) => {
        if (classFilter !== 'all' && s.class !== classFilter) {
            return false;
        }

        if (statusFilter === 'activity_pending' && s.activity_logged) {
            return false;
        }

        if (
            ['none', 'school', 'home', 'absent'].includes(statusFilter) &&
            (s.attendance?.status ?? 'none') !== statusFilter
        ) {
            return false;
        }

        if (query && !s.name.toLowerCase().includes(query.toLowerCase())) {
            return false;
        }

        return true;
    });

    return (
        <AppShell nav={teacherNav} bottomNav={teacherBottomNav} title={t('teacher')}>
            <PageHeader
                title={`${t('welcome')}, ${props.auth.user.name.split(' ')[0]}`}
                description={t('teacher_dashboard_subtitle')}
            >
                <DateChip />
                <Link href="/teacher/activities" className="hidden sm:block">
                    <Button className="gap-1.5">
                        <CalendarCheck className="size-4" aria-hidden="true" />
                        {t('record_new')}
                    </Button>
                </Link>
            </PageHeader>

            {/* Quick actions: only destinations not already in the bottom bar. */}
            <div className="mb-5 grid grid-cols-2 gap-3">
                {actions.map((action) => (
                    <Link
                        key={action.href}
                        href={action.href}
                        className="flex items-center gap-3 rounded-2xl border bg-card p-3 transition-colors hover:bg-muted/50"
                    >
                        <span
                            className={`flex size-11 shrink-0 items-center justify-center rounded-xl ${action.tint}`}
                        >
                            <action.icon className="size-5" aria-hidden="true" />
                        </span>
                        <span className="min-w-0 text-sm font-medium">{action.label}</span>
                    </Link>
                ))}
            </div>

            {/* Three equal, compact statistics — labels wrap instead of truncating. */}
            <div className="mb-5 grid grid-cols-3 gap-2">
                <StatCard compact label={t('students')} value={students.length} icon={Users} />
                <StatCard
                    compact
                    label={t('activities_today')}
                    value={activityCount}
                    icon={CalendarCheck}
                />
                <StatCard compact label={t('memos')} value={memoCount} icon={FileText} />
            </div>

            {/* Students — cards on mobile, table on desktop */}
            <Card className="mb-4 rounded-2xl border-0 shadow-sm">
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-base">
                        {t('students')}
                        <span className="text-xs font-normal text-muted-foreground">
                            ({filteredStudents.length}/{students.length})
                        </span>
                    </CardTitle>
                </CardHeader>

                {/* Filter bar */}
                <div className="space-y-2 border-y px-4 py-3">
                    <div className="flex flex-wrap items-center gap-2">
                        {!assignedClass && (
                            <div className="flex min-w-0 flex-1 gap-0.5 overflow-x-auto rounded-lg border p-0.5 sm:flex-none">
                                <button
                                    type="button"
                                    onClick={() => setClassFilter('all')}
                                    className={`shrink-0 rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                        classFilter === 'all'
                                            ? 'bg-brand-navy text-white'
                                            : 'text-muted-foreground hover:bg-muted'
                                    }`}
                                >
                                    {t('all')}
                                </button>
                                {classOptions.map((value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        onClick={() => setClassFilter(value)}
                                        className={`shrink-0 rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                            classFilter === value
                                                ? 'bg-brand-navy text-white'
                                                : 'text-muted-foreground hover:bg-muted'
                                        }`}
                                    >
                                        {classLabel(value)}
                                    </button>
                                ))}
                            </div>
                        )}

                        <Select value={statusFilter} onValueChange={setStatusFilter}>
                            <SelectTrigger className="h-9 w-full sm:w-44" aria-label={t('status')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('all')}</SelectItem>
                                <SelectItem value="activity_pending">
                                    {t('activity_pending')}
                                </SelectItem>
                                <SelectItem value="none">{t('not_arrived')}</SelectItem>
                                <SelectItem value="school">{t('at_school')}</SelectItem>
                                <SelectItem value="home">{t('back_home')}</SelectItem>
                                <SelectItem value="absent">{t('absent')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="relative">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={t('search_name')}
                            aria-label={t('search_name')}
                            className="pl-9"
                        />
                    </div>
                </div>

                <CardContent className="space-y-3 pt-4 lg:hidden">
                    {filteredStudents.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            {t('no_match')}
                        </p>
                    ) : (
                        filteredStudents.map((s) => (
                            <div key={s.id} className="rounded-xl border p-3">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-semibold">{s.name}</p>
                                    <p className="text-[11px] text-muted-foreground">
                                        {classLabel(s.class)}
                                    </p>
                                </div>

                                <div className="mt-2.5 space-y-1.5 rounded-lg bg-muted/40 px-2.5 py-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-[11px] font-medium text-muted-foreground">
                                            {t('daily_activities')}
                                        </span>
                                        <StatusBadge
                                            status={s.activity_logged ? 'paid' : 'unpaid'}
                                            label={
                                                s.activity_logged
                                                    ? t('activity_logged')
                                                    : t('activity_pending')
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-1.5">
                                        <span className="text-[11px] font-medium text-muted-foreground">
                                            {t('attendance')}
                                        </span>
                                        <AttendanceStatusChip attendance={s.attendance} />
                                    </div>
                                    <AttendanceActions
                                        studentId={s.id}
                                        studentName={s.name}
                                        attendance={s.attendance}
                                        role="teacher"
                                        contextual
                                        showChip={false}
                                    />
                                </div>
                            </div>
                        ))
                    )}
                </CardContent>
                <CardContent className="hidden lg:block">
                    {filteredStudents.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            {t('no_match')}
                        </p>
                    ) : (
                        <Table containerClassName="max-h-[65vh] overscroll-contain">
                            <TableHeader className="[&_th]:sticky [&_th]:top-0 [&_th]:z-10 [&_th]:bg-muted">
                                <TableRow className="bg-muted/40">
                                    <TableHead>{t('name')}</TableHead>
                                    <TableHead>{t('class')}</TableHead>
                                    <TableHead>{t('daily_activities')}</TableHead>
                                    <TableHead>{t('attendance')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filteredStudents.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell className="font-medium">{s.name}</TableCell>
                                        <TableCell>{classLabel(s.class)}</TableCell>
                                        <TableCell>
                                            {s.activity_logged ? (
                                                <StatusBadge status="paid" label={t('logged')} />
                                            ) : (
                                                <StatusBadge
                                                    status="neutral"
                                                    label={t('not_logged')}
                                                />
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <div className="min-w-[220px]">
                                                <AttendanceActions
                                                    studentId={s.id}
                                                    studentName={s.name}
                                                    attendance={s.attendance}
                                                    role="teacher"
                                                />
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>

            {/* Recent activities */}
            <Card className="rounded-2xl border-0 shadow-sm">
                <CardHeader className="flex-row items-center justify-between pb-2">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <History className="size-4 text-primary" aria-hidden="true" />
                        {t('recent_records')}
                    </CardTitle>
                    {recentActivities.length > 0 && (
                        <Link
                            href="/teacher/activities"
                            className="text-xs font-medium text-primary"
                        >
                            {t('view_all')}
                        </Link>
                    )}
                </CardHeader>
                <CardContent>
                    {recentActivities.length === 0 ? (
                        <div className="flex items-center gap-2 rounded-lg bg-muted/40 px-3 py-2.5 text-xs text-muted-foreground">
                            <History className="size-4 shrink-0" aria-hidden="true" />
                            {t('no_recent_records')}
                        </div>
                    ) : (
                        <div className="divide-y rounded-xl border">
                            {recentActivities.map((activity) => (
                                <div
                                    key={activity.id}
                                    className="flex items-center gap-2.5 px-3 py-2"
                                >
                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent text-accent-foreground">
                                        <CalendarCheck className="size-4" aria-hidden="true" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium">
                                            {activity.student}
                                        </p>
                                        <p className="text-[11px] text-muted-foreground">
                                            {t(activity.type)} · {activity.date}
                                            {activity.time ? ` · ${activity.time}` : ''}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppShell>
    );
}
