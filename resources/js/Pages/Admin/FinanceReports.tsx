import { router } from '@inertiajs/react';
import { Download, TrendingUp } from 'lucide-react';

import PageHeader from '@/Components/page-header';
import StatCard from '@/Components/stat-card';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { useI18n } from '@/lib/i18n';
import { adminBottomNav, adminNav } from '@/lib/navigation';
import { formatMoney } from '@/lib/utils';
import AppShell from '@/Layouts/app-shell';

type Data = {
    filters: { year: number; month: number | null; centre_id: number | null; class: string | null };
    summary: {
        billed: number;
        collected: number;
        outstanding: number;
        overdue: number;
        invoice_count: number;
        outstanding_count: number;
        payment_count: number;
    };
    aging: Array<{ key: string; label: string; count: number; amount: number }>;
    byClass: Array<{ class: string; count: number; billed: number; collected: number; outstanding: number }>;
    byItem: Array<{ category: string; count: number; charges: number; discounts: number; net: number }>;
    byMethod: Array<{ method: string; label: string; count: number; gross: number; refunded: number; net: number }>;
};

export default function FinanceReports({
    data,
    centres,
    classes,
    years,
    monthOptions,
}: {
    data: Data;
    centres: Array<{ id: number; name: string; short_name: string | null }>;
    classes: string[];
    years: number[];
    monthOptions: Array<{ value: number; label: string }>;
}) {
    const { t } = useI18n();
    const filters = data.filters;

    const visit = (params: Record<string, string | number>) =>
        router.get('/admin/finance-reports', { ...filters, ...params }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <PageHeader title={t('finance.finance_reports')} description={t('finance.finance_reports_desc')}>
                <Button asChild variant="outline" className="gap-1.5">
                    <a href={route('admin.finance-reports.export', { type: 'class', ...filters })}>
                        <Download className="size-4" />
                        {t('finance.export_csv')}
                    </a>
                </Button>
            </PageHeader>

            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Select value={String(filters.year)} onValueChange={(value) => visit({ year: value })}>
                    <SelectTrigger className="w-28"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        {years.map((year) => <SelectItem key={year} value={String(year)}>{year}</SelectItem>)}
                    </SelectContent>
                </Select>
                <Select
                    value={filters.month ? String(filters.month) : '__all'}
                    onValueChange={(value) => visit({ month: value === '__all' ? '' : value })}
                >
                    <SelectTrigger className="w-36"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="__all">{t('all_months')}</SelectItem>
                        {monthOptions.map((month) => (
                            <SelectItem key={month.value} value={String(month.value)}>{month.label}</SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select
                    value={filters.centre_id ? String(filters.centre_id) : '__all'}
                    onValueChange={(value) => visit({ centre_id: value === '__all' ? '' : value })}
                >
                    <SelectTrigger className="w-44"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="__all">{t('all_centres')}</SelectItem>
                        {centres.map((centre) => (
                            <SelectItem key={centre.id} value={String(centre.id)}>
                                {centre.short_name ?? centre.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select
                    value={filters.class ?? '__all'}
                    onValueChange={(value) => visit({ class: value === '__all' ? '' : value })}
                >
                    <SelectTrigger className="w-40"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="__all">{t('all_classes')}</SelectItem>
                        {classes.map((value) => <SelectItem key={value} value={value}>{value}</SelectItem>)}
                    </SelectContent>
                </Select>
            </div>

            <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label={t('finance.billed')} value={formatMoney(data.summary.billed)} icon={TrendingUp} />
                <StatCard label={t('finance.collected')} value={formatMoney(data.summary.collected)} icon={TrendingUp} />
                <StatCard label={t('finance.outstanding')} value={formatMoney(data.summary.outstanding)} icon={TrendingUp} />
                <StatCard label={t('finance.overdue')} value={formatMoney(data.summary.overdue)} icon={TrendingUp} />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">{t('finance.aging')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-1.5">
                        {data.aging.map((bucket) => (
                            <div key={bucket.key} className="flex items-center justify-between rounded-xl bg-muted/50 px-3 py-2 text-sm">
                                <span>{bucket.label}</span>
                                <span className="font-medium">{bucket.count} · {formatMoney(bucket.amount)}</span>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">{t('finance.by_method')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-1.5">
                        {data.byMethod.length === 0 ? (
                            <p className="py-4 text-center text-sm text-muted-foreground">{t('no_data')}</p>
                        ) : data.byMethod.map((method) => (
                            <div key={method.method} className="flex items-center justify-between rounded-xl bg-muted/50 px-3 py-2 text-sm">
                                <span>{method.label}</span>
                                <span className="text-right">
                                    <span className="block font-medium">{formatMoney(method.net)}</span>
                                    <span className="text-[11px] text-muted-foreground">
                                        {method.count} · {t('finance.refunded')} {formatMoney(method.refunded)}
                                    </span>
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">{t('finance.by_class')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-1.5">
                        {data.byClass.map((row) => (
                            <div key={row.class} className="flex items-center justify-between rounded-xl bg-muted/50 px-3 py-2 text-sm">
                                <span>{row.class}</span>
                                <span className="text-right">
                                    <span className="block font-medium">{formatMoney(row.billed)}</span>
                                    <span className="text-[11px] text-muted-foreground">
                                        {t('finance.collected')} {formatMoney(row.collected)} · {t('finance.balance')} {formatMoney(row.outstanding)}
                                    </span>
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">{t('finance.by_item')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-1.5">
                        {data.byItem.map((row) => (
                            <div key={row.category} className="flex items-center justify-between rounded-xl bg-muted/50 px-3 py-2 text-sm">
                                <span>{row.category}</span>
                                <span className="text-right">
                                    <span className="block font-medium">{formatMoney(row.net)}</span>
                                    <span className="text-[11px] text-muted-foreground">
                                        {row.count} · {t('finance.discount')} {formatMoney(row.discounts)}
                                    </span>
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </AppShell>
    );
}
