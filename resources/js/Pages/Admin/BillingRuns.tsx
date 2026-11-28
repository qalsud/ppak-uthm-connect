import { Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, ChevronRight, ReceiptText } from 'lucide-react';
import { useState } from 'react';

import EmptyState from '@/Components/empty-state';
import PageHeader from '@/Components/page-header';
import Pagination from '@/Components/pagination';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { FormCheckbox, FormField, FormGrid } from '@/Components/ui/form-field';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { formatDate } from '@/lib/date';
import { useI18n } from '@/lib/i18n';
import { adminBottomNav, adminNav } from '@/lib/navigation';
import type { Paginator } from '@/types';
import AppShell from '@/Layouts/app-shell';

type FeeItem = { id: number; name: string; default_amount: string; category: string; is_recurring: boolean };

type Run = {
    id: number;
    billing_year: number;
    billing_month: number;
    month: string;
    due_on: string | null;
    status: 'draft' | 'published' | 'cancelled';
    centre: string | null;
    class: string | null;
    creator: string | null;
    invoices_count: number;
    published_at: string | null;
};

export default function BillingRuns({
    runs,
    feeItems,
    centres,
    classes,
    filters,
    years,
    defaults,
}: {
    runs: Paginator<Run>;
    feeItems: FeeItem[];
    centres: Array<{ id: number; name: string; short_name: string | null }>;
    classes: string[];
    filters: { year: number; status: string };
    years: number[];
    defaults: { billing_year: number; billing_month: number; due_on: string; due_day: number };
}) {
    const { t } = useI18n();
    const [open, setOpen] = useState(false);

    const form = useForm({
        billing_year: String(defaults.billing_year),
        billing_month: String(defaults.billing_month),
        due_on: defaults.due_on,
        centre_id: '',
        class: '',
        notes: '',
        fee_item_ids: feeItems.filter((item) => item.is_recurring).map((item) => item.id) as number[],
    });

    const toggleItem = (id: number, checked: boolean) =>
        form.setData(
            'fee_item_ids',
            checked ? [...form.data.fee_item_ids, id] : form.data.fee_item_ids.filter((value) => value !== id),
        );

    const submit = () =>
        form.post(route('admin.billing-runs.store'), {
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });

    const visit = (params: Record<string, string | number>) =>
        router.get('/admin/billing-runs', params, { preserveState: true, preserveScroll: true });

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <PageHeader title={t('finance.billing_runs')} description={t('finance.billing_runs_desc')}>
                <Button onClick={() => setOpen((value) => !value)} className="gap-1.5">
                    <CalendarPlus className="size-4" />
                    {t('finance.create_billing_run')}
                </Button>
            </PageHeader>

            {open && (
                <Card className="mb-5 rounded-2xl border-0 shadow-sm">
                    <CardContent className="space-y-4 pt-5">
                        <FormGrid>
                            <FormField label={t('finance.billing_year')} error={form.errors.billing_year}>
                                <Input
                                    type="number"
                                    value={form.data.billing_year}
                                    onChange={(e) => form.setData('billing_year', e.target.value)}
                                />
                            </FormField>
                            <FormField label={t('finance.billing_month')} error={form.errors.billing_month}>
                                <Input
                                    type="number"
                                    min="1"
                                    max="12"
                                    value={form.data.billing_month}
                                    onChange={(e) => form.setData('billing_month', e.target.value)}
                                />
                            </FormField>
                            <FormField label={t('finance.due')} error={form.errors.due_on}>
                                <Input
                                    type="date"
                                    value={form.data.due_on}
                                    onChange={(e) => form.setData('due_on', e.target.value)}
                                />
                            </FormField>
                            <FormField label={t('centre')} error={form.errors.centre_id}>
                                <Select
                                    value={form.data.centre_id || '__all'}
                                    onValueChange={(value) => form.setData('centre_id', value === '__all' ? '' : value)}
                                >
                                    <SelectTrigger><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__all">{t('all_centres')}</SelectItem>
                                        {centres.map((centre) => (
                                            <SelectItem key={centre.id} value={String(centre.id)}>
                                                {centre.short_name ?? centre.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField label={t('class')} error={form.errors.class}>
                                <Select
                                    value={form.data.class || '__all'}
                                    onValueChange={(value) => form.setData('class', value === '__all' ? '' : value)}
                                >
                                    <SelectTrigger><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__all">{t('all_classes')}</SelectItem>
                                        {classes.map((value) => (
                                            <SelectItem key={value} value={value}>{value}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField label={t('notes')} error={form.errors.notes} className="sm:col-span-2">
                                <Textarea
                                    rows={2}
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                />
                            </FormField>
                        </FormGrid>

                        <div>
                            <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                {t('finance.fee_items')}
                            </p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {feeItems.map((item) => (
                                    <FormCheckbox
                                        key={item.id}
                                        label={`${item.name} · RM ${Number(item.default_amount).toFixed(2)}`}
                                        checked={form.data.fee_item_ids.includes(item.id)}
                                        onChange={(checked) => toggleItem(item.id, checked)}
                                    />
                                ))}
                            </div>
                            {form.errors.fee_item_ids && (
                                <p className="mt-1 text-xs text-destructive">{form.errors.fee_item_ids}</p>
                            )}
                        </div>

                        <div className="flex justify-end gap-2">
                            <Button variant="outline" onClick={() => setOpen(false)}>{t('cancel')}</Button>
                            <Button onClick={submit} disabled={form.processing}>
                                {form.processing ? t('saving') : t('finance.preview')}
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            )}

            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Select value={String(filters.year)} onValueChange={(value) => visit({ year: value, status: filters.status })}>
                    <SelectTrigger className="w-36"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        {years.map((year) => (
                            <SelectItem key={year} value={String(year)}>{year}</SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select
                    value={filters.status || '__all'}
                    onValueChange={(value) => visit({ year: filters.year, status: value === '__all' ? '' : value })}
                >
                    <SelectTrigger className="w-44"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="__all">{t('status_all')}</SelectItem>
                        <SelectItem value="draft">{t('finance.draft')}</SelectItem>
                        <SelectItem value="published">{t('finance.published')}</SelectItem>
                        <SelectItem value="cancelled">{t('finance.cancelled')}</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <Card className="overflow-hidden rounded-2xl border-0 shadow-sm">
                {runs.data.length === 0 ? (
                    <EmptyState icon={ReceiptText} title={t('finance.no_billing_runs')} />
                ) : (
                    <div className="divide-y">
                        {runs.data.map((run) => (
                            <Link
                                key={run.id}
                                href={route('admin.billing-runs.show', run.id)}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-muted/50"
                            >
                                <div className="min-w-0">
                                    <p className="flex flex-wrap items-center gap-2 font-medium">
                                        {run.month} {run.billing_year}
                                        <Badge
                                            variant={run.status === 'published' ? 'default' : run.status === 'draft' ? 'secondary' : 'outline'}
                                        >
                                            {t(`finance.${run.status}`)}
                                        </Badge>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {run.centre ?? t('all_centres')} · {run.class ?? t('all_classes')} · {run.invoices_count} {t('finance.invoices')}
                                        {run.due_on ? ` · ${t('finance.due')} ${formatDate(run.due_on)}` : ''}
                                        {run.creator ? ` · ${run.creator}` : ''}
                                    </p>
                                </div>
                                <ChevronRight className="size-4 text-muted-foreground" />
                            </Link>
                        ))}
                    </div>
                )}

                <Pagination links={runs.links} from={runs.from} to={runs.to} total={runs.total} />
            </Card>
        </AppShell>
    );
}
