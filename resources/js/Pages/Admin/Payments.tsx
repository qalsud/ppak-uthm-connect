import { Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, Eye, Plus, Receipt, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';

import ConfirmDialog from '@/Components/confirm-dialog';
import EmptyState from '@/Components/empty-state';
import FormDialog from '@/Components/form-dialog';
import IconButton from '@/Components/icon-button';
import PageHeader from '@/Components/page-header';
import Pagination from '@/Components/pagination';
import StatCard from '@/Components/stat-card';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { FormField, FormGrid } from '@/Components/ui/form-field';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { formatDate } from '@/lib/date';
import { useI18n } from '@/lib/i18n';
import { useServerSearch } from '@/lib/hooks';
import { useClassLabel as useClassLabelHook } from '@/lib/lists';
import { adminBottomNav, adminNav } from '@/lib/navigation';
import { formatMoney } from '@/lib/utils';
import type { Paginator } from '@/types';
import AppShell from '@/Layouts/app-shell';

type Invoice = {
    id: number;
    invoice_no: string | null;
    billing_year: number;
    billing_month: number;
    month: string;
    amount: string;
    amount_paid: string;
    balance: number;
    status: 'draft' | 'unpaid' | 'partial' | 'paid' | 'void';
    paid_on: string | null;
    due_on: string | null;
    overdue: boolean;
    items_count: number;
    student: { id: number; name: string; class: string };
};

export default function Payments({
    records,
    monthOptions,
    classes,
    students,
    feeItems,
    summary,
    filters,
    years,
}: {
    records: Paginator<Invoice>;
    monthOptions: Array<{ value: number; label: string }>;
    classes: string[];
    students: Array<{ id: number; name: string; class: string }>;
    feeItems: Array<{ id: number; name: string; default_amount: string; category: string }>;
    summary: { billed: number; collected: number; outstanding: number; overdue_count: number; invoice_count: number };
    filters: { year: number; month: number | null; class: string; status: string; search: string };
    years: number[];
}) {
    const { t } = useI18n();
    const classLabel = useClassLabelHook();
    const [open, setOpen] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<Invoice | null>(null);

    const [search, setSearch] = useServerSearch(filters.search, (value) =>
        visit({ ...filters, search: value }),
    );

    const form = useForm({
        student_id: '',
        fee_item_id: '',
        billing_year: String(filters.year),
        billing_month: String(filters.month ?? new Date().getMonth() + 1),
        due_on: '',
        description: '',
        amount: '',
    });

    const visit = (params: Record<string, string | number | null>) =>
        router.get('/admin/payments', params, { preserveState: true, preserveScroll: true, replace: true });

    const submit = () =>
        form.post(route('admin.payments.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });

    const markPaid = (invoice: Invoice) =>
        router.patch(route('admin.payments.status', invoice.id), { status: 'paid' }, { preserveScroll: true });

    const confirmRemove = () => {
        if (!deleteTarget) {
            return;
        }

        router.delete(route('admin.payments.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => setDeleteTarget(null),
        });
    };

    const statusVariant = (status: Invoice['status']) =>
        status === 'paid' ? 'paid' : status === 'partial' ? 'pending' : status === 'void' ? 'rejected' : 'unpaid';

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <PageHeader title={t('invoices')} description={t('track_fees_desc')}>
                <Link href={route('admin.billing-runs.index')}>
                    <Button variant="outline" className="gap-1.5">
                        <CalendarPlus className="size-4" />
                        {t('finance.billing_runs')}
                    </Button>
                </Link>
                <Button onClick={() => setOpen(true)} className="gap-1.5">
                    <Plus className="size-4" />
                    {t('finance.invoice')}
                </Button>
            </PageHeader>

            <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label={t('finance.billed')} value={formatMoney(summary.billed)} icon={Receipt} />
                <StatCard label={t('finance.collected')} value={formatMoney(summary.collected)} icon={Receipt} />
                <StatCard label={t('finance.outstanding')} value={formatMoney(summary.outstanding)} icon={Receipt} />
                <StatCard label={t('finance.overdue')} value={summary.overdue_count} icon={Receipt} />
            </div>

            <Card className="overflow-hidden rounded-2xl border-0 shadow-sm">
                <div className="flex flex-wrap items-center gap-2 border-b px-4 py-3">
                    <Select value={String(filters.year)} onValueChange={(value) => visit({ ...filters, year: value })}>
                        <SelectTrigger className="w-28"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {years.map((year) => (
                                <SelectItem key={year} value={String(year)}>{year}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.month ? String(filters.month) : '__all'}
                        onValueChange={(value) => visit({ ...filters, month: value === '__all' ? '' : value })}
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
                        value={filters.class || '__all'}
                        onValueChange={(value) => visit({ ...filters, class: value === '__all' ? '' : value })}
                    >
                        <SelectTrigger className="w-40"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all">{t('all_classes')}</SelectItem>
                            {classes.map((value) => (
                                <SelectItem key={value} value={value}>{classLabel(value)}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || '__all'}
                        onValueChange={(value) => visit({ ...filters, status: value === '__all' ? '' : value })}
                    >
                        <SelectTrigger className="w-40"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all">{t('status_all')}</SelectItem>
                            <SelectItem value="unpaid">{t('finance.unpaid')}</SelectItem>
                            <SelectItem value="partial">{t('finance.partial')}</SelectItem>
                            <SelectItem value="paid">{t('finance.paid')}</SelectItem>
                            <SelectItem value="draft">{t('finance.draft')}</SelectItem>
                            <SelectItem value="void">{t('finance.void')}</SelectItem>
                        </SelectContent>
                    </Select>

                    <div className="relative w-full min-w-48 flex-1 sm:w-auto">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={t('search_students')}
                            className="pl-9"
                        />
                    </div>
                </div>

                {records.data.length === 0 ? (
                    <EmptyState icon={Receipt} title={t('finance.no_invoices')} />
                ) : (
                    <>
                        <div className="space-y-2 p-3 lg:hidden">
                            {records.data.map((invoice) => (
                                <div key={invoice.id} className="rounded-xl border p-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <p className="font-medium">{invoice.student.name}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {classLabel(invoice.student.class)} · {invoice.month} {invoice.billing_year}
                                            </p>
                                            <p className="text-sm font-semibold">RM {Number(invoice.amount).toFixed(2)}</p>
                                            <p className="text-[11px] text-muted-foreground">
                                                {t('finance.balance')}: RM {invoice.balance.toFixed(2)}
                                            </p>
                                        </div>
                                        <StatusBadge status={statusVariant(invoice.status)} label={t(`finance.${invoice.status}`)} />
                                    </div>
                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                        <Link href={route('admin.payments.show', invoice.id)}>
                                            <Button size="sm" variant="outline" className="gap-1.5">
                                                <Eye className="size-3.5" />
                                                {t('view')}
                                            </Button>
                                        </Link>
                                        {invoice.balance > 0 && !['draft', 'void'].includes(invoice.status) && (
                                            <Button size="sm" variant="outline" onClick={() => markPaid(invoice)}>
                                                {t('mark_paid')}
                                            </Button>
                                        )}
                                        {['paid', 'partial'].includes(invoice.status) && (
                                            <IconButton asChild label={t('view_receipt')}>
                                                <a href={route('admin.payments.receipt', invoice.id)}>
                                                    <Receipt className="size-4" />
                                                </a>
                                            </IconButton>
                                        )}
                                        <IconButton destructive label={t('delete')} onClick={() => setDeleteTarget(invoice)}>
                                            <Trash2 className="size-4" />
                                        </IconButton>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="hidden overflow-x-auto lg:block">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/40 text-left">
                                    <tr>
                                        <th className="px-4 py-2">{t('student')}</th>
                                        <th className="px-4 py-2">{t('finance.invoice_no')}</th>
                                        <th className="px-4 py-2">{t('finance.period')}</th>
                                        <th className="px-4 py-2">{t('finance.total')}</th>
                                        <th className="px-4 py-2">{t('finance.balance')}</th>
                                        <th className="px-4 py-2">{t('status')}</th>
                                        <th className="px-4 py-2">{t('finance.due')}</th>
                                        <th className="px-4 py-2 text-right">{t('actions')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {records.data.map((invoice) => (
                                        <tr key={invoice.id}>
                                            <td className="px-4 py-2 font-medium">{invoice.student.name}</td>
                                            <td className="px-4 py-2 font-mono text-xs">{invoice.invoice_no}</td>
                                            <td className="px-4 py-2">{invoice.month} {invoice.billing_year}</td>
                                            <td className="px-4 py-2">RM {Number(invoice.amount).toFixed(2)}</td>
                                            <td className="px-4 py-2">RM {invoice.balance.toFixed(2)}</td>
                                            <td className="px-4 py-2">
                                                <StatusBadge status={statusVariant(invoice.status)} label={t(`finance.${invoice.status}`)} />
                                            </td>
                                            <td className="px-4 py-2">
                                                {invoice.due_on ? formatDate(invoice.due_on) : '—'}
                                                {invoice.overdue && (
                                                    <span className="ml-1 text-[11px] font-medium text-rose-600">{t('finance.overdue')}</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                <Link href={route('admin.payments.show', invoice.id)}>
                                                    <IconButton label={t('view')}>
                                                        <Eye className="size-4" />
                                                    </IconButton>
                                                </Link>
                                                {invoice.balance > 0 && !['draft', 'void'].includes(invoice.status) && (
                                                    <Button size="sm" variant="outline" className="ml-1" onClick={() => markPaid(invoice)}>
                                                        {t('mark_paid')}
                                                    </Button>
                                                )}
                                                {['paid', 'partial'].includes(invoice.status) && (
                                                    <IconButton asChild label={t('view_receipt')}>
                                                        <a href={route('admin.payments.receipt', invoice.id)}>
                                                            <Receipt className="size-4" />
                                                        </a>
                                                    </IconButton>
                                                )}
                                                <IconButton destructive label={t('delete')} onClick={() => setDeleteTarget(invoice)}>
                                                    <Trash2 className="size-4" />
                                                </IconButton>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Pagination links={records.links} from={records.from} to={records.to} total={records.total} />
                    </>
                )}
            </Card>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={t('finance.invoice')}
                onSubmit={submit}
                submitLabel={t('create')}
                processing={form.processing}
            >
                <FormField label={t('student')} error={form.errors.student_id}>
                    <Select value={form.data.student_id} onValueChange={(value) => form.setData('student_id', value)}>
                        <SelectTrigger><SelectValue placeholder={t('select_student')} /></SelectTrigger>
                        <SelectContent>
                            {students.map((student) => (
                                <SelectItem key={student.id} value={String(student.id)}>
                                    {student.name} · {classLabel(student.class)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField label={t('finance.fee_item')} error={form.errors.fee_item_id}>
                    <Select
                        value={form.data.fee_item_id || '__none'}
                        onValueChange={(value) => {
                            const item = feeItems.find((entry) => String(entry.id) === value);
                            form.setData({
                                ...form.data,
                                fee_item_id: value === '__none' ? '' : value,
                                description: item?.name ?? '',
                                amount: '',
                            });
                        }}
                    >
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__none">{t('monthly_fee')}</SelectItem>
                            {feeItems.map((item) => (
                                <SelectItem key={item.id} value={String(item.id)}>{item.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormGrid>
                    <FormField label={t('finance.billing_year')} error={form.errors.billing_year}>
                        <Input type="number" value={form.data.billing_year} onChange={(e) => form.setData('billing_year', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.billing_month')} error={form.errors.billing_month}>
                        <Input type="number" min="1" max="12" value={form.data.billing_month} onChange={(e) => form.setData('billing_month', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.due')} error={form.errors.due_on}>
                        <Input type="date" value={form.data.due_on} onChange={(e) => form.setData('due_on', e.target.value)} />
                    </FormField>
                    <FormField label={`${t('amount')} (RM)`} error={form.errors.amount}>
                        <Input type="number" step="0.01" min="0" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                    </FormField>
                    <FormField label={t('description')} error={form.errors.description} className="sm:col-span-2">
                        <Input value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </FormField>
                </FormGrid>
            </FormDialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title={t('delete')}
                description={`${deleteTarget?.student.name ?? ''} · ${deleteTarget?.month ?? ''}`}
                confirmLabel={t('delete')}
                onConfirm={confirmRemove}
            />
        </AppShell>
    );
}
