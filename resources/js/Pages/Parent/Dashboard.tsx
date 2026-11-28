import { Link, usePage } from '@inertiajs/react';
import {
    ChevronRight,
    FileText,
    GraduationCap,
    UserCheck,
    Users,
    Wallet,
} from 'lucide-react';

import AttendanceStatusChip from '@/Components/attendance-status-chip';
import DateChip from '@/Components/date-chip';
import PageHeader from '@/Components/page-header';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import type { AttendanceSummary } from '@/lib/attendance';
import { useI18n } from '@/lib/i18n';
import { useClassLabel as useClassLabelHook } from '@/lib/lists';
import { parentBottomNav, parentNav } from '@/lib/navigation';
import { cn, formatMoney } from '@/lib/utils';
import type { PageProps } from '@/types';
import AppShell from '@/Layouts/app-shell';

type Child = {
    id: number;
    name: string;
    age: number | null;
    class: string;
    centre?: { name: string } | null;
    unpaid: number;
    attendance?: AttendanceSummary;
};

type Page = PageProps<{
    children: Child[];
    unpaidTotal: number;
    memoCount: number;
    unreadCount: number;
}>;

export default function ParentDashboard() {
    const { t } = useI18n();
    const classLabel = useClassLabelHook();
    const { props } = usePage<Page>();

    const children = props.children as Page['children'];
    const unpaidTotal = (props.unpaidTotal as number) ?? 0;
    const memoCount = (props.memoCount as number) ?? 0;
    const checkedIn = children.filter((child) =>
        ['school', 'home'].includes(child.attendance?.status ?? 'none'),
    ).length;

    return (
        <AppShell nav={parentNav} bottomNav={parentBottomNav} title={t('parent')}>
            <PageHeader
                title={`${t('welcome')}, ${props.auth.user.name.split(' ')[0]}`}
                description={t('parent_dashboard_subtitle')}
            >
                <DateChip />
            </PageHeader>

            {/* Compact overview — real attendance data, no decorative stats. */}
            <div className="mb-4 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1.5 font-medium">
                    <Users className="size-3.5" aria-hidden="true" />
                    {children.length} {t('children').toLowerCase()}
                </span>
                <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1.5 font-medium text-emerald-700">
                    <UserCheck className="size-3.5" aria-hidden="true" />
                    {checkedIn} {t('checked_in')}
                </span>
            </div>

            {unpaidTotal > 0 && (
                <Card className="mb-5 rounded-2xl border-amber-200 bg-amber-50 shadow-none">
                    <CardContent className="flex items-center gap-3 p-3.5">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                            <Wallet className="size-4" aria-hidden="true" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="text-[11px] font-medium text-amber-700">
                                {t('outstanding_payment')}
                            </p>
                            <p className="text-base font-bold leading-tight text-amber-900">
                                {formatMoney(unpaidTotal)}
                            </p>
                        </div>
                        <Button asChild size="sm" className="shrink-0">
                            <Link href="/parent/financials">{t('pay_now')}</Link>
                        </Button>
                    </CardContent>
                </Card>
            )}

            {/* Children are the primary content, so they come before any
                secondary shortcuts. */}
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-sm font-semibold text-foreground">{t('children')}</h2>
                <span className="text-xs text-muted-foreground">{children.length}</span>
            </div>

            {children.length === 0 ? (
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="flex items-center gap-3 p-4 text-sm text-muted-foreground">
                        <Users className="size-4 shrink-0" aria-hidden="true" />
                        {t('no_children')}
                    </CardContent>
                </Card>
            ) : (
                <div className="space-y-3">
                    {children.map((child) => {
                        const status = child.attendance?.status ?? 'none';
                        const hasUpdate = status !== 'none';
                        const absenceDetail =
                            child.attendance?.absence_note ?? child.attendance?.absence_reason;

                        return (
                            <Card key={child.id} className="rounded-2xl border-0 shadow-sm">
                                <CardContent className="p-4">
                                    <div className="flex items-start gap-3">
                                        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-navy text-white">
                                            <GraduationCap className="size-5" aria-hidden="true" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-semibold text-foreground">
                                                {child.name}
                                            </p>
                                            <p className="truncate text-[11px] text-muted-foreground">
                                                {child.centre ? `${child.centre.name} · ` : ''}
                                                {classLabel(child.class)}
                                            </p>
                                        </div>
                                    </div>

                                    {child.attendance?.health_note && (
                                        <p className="mt-2 truncate rounded-lg bg-amber-50 px-2.5 py-1.5 text-[11px] text-amber-700">
                                            {child.attendance.health_note}
                                        </p>
                                    )}

                                    {status === 'absent' && absenceDetail && (
                                        <p className="mt-2 truncate rounded-lg bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-700">
                                            {absenceDetail}
                                        </p>
                                    )}

                                    <div className="mt-2.5">
                                        <AttendanceStatusChip attendance={child.attendance} />
                                    </div>

                                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                                        <span className="inline-flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                            <span
                                                className={cn(
                                                    'size-1.5 rounded-full',
                                                    hasUpdate ? 'bg-emerald-500' : 'bg-slate-300',
                                                )}
                                            />
                                            {hasUpdate
                                                ? t('updated_by_teacher')
                                                : t('no_update_yet')}
                                        </span>
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="h-8 shrink-0 gap-1 rounded-lg px-2.5 text-xs"
                                        >
                                            <Link
                                                href={route('parent.children.show', {
                                                    student: child.id,
                                                })}
                                            >
                                                {t('view_updates')}
                                                <ChevronRight
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            )}

            {/* Secondary destinations that are not in the bottom bar stay
                reachable, but sit below the children section. */}
            <div className="mt-4 grid grid-cols-2 gap-2.5">
                <Link
                    href="/parent/memos"
                    className="flex items-center gap-2.5 rounded-xl border bg-card px-3 py-2.5 transition-colors hover:bg-muted/50"
                >
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-sky-100 text-sky-600">
                        <FileText className="size-4" aria-hidden="true" />
                    </span>
                    <span className="min-w-0 flex-1 truncate text-xs font-medium">
                        {t('memos')}
                    </span>
                    <span className="text-[11px] text-muted-foreground">{memoCount}</span>
                </Link>
                <Link
                    href="/parent/teachers"
                    className="flex items-center gap-2.5 rounded-xl border bg-card px-3 py-2.5 transition-colors hover:bg-muted/50"
                >
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-violet-600">
                        <Users className="size-4" aria-hidden="true" />
                    </span>
                    <span className="min-w-0 flex-1 truncate text-xs font-medium">
                        {t('teachers')}
                    </span>
                </Link>
            </div>
        </AppShell>
    );
}
