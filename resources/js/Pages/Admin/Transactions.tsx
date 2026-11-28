import { router, useForm } from '@inertiajs/react';
import { CreditCard, Plus, RotateCcw, Search } from 'lucide-react';
import { useState } from 'react';

import EmptyState from '@/Components/empty-state';
import FormDialog from '@/Components/form-dialog';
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
import { Textarea } from '@/Components/ui/textarea';
import { formatDate } from '@/lib/date';
import { useServerSearch } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { adminBottomNav, adminNav } from '@/lib/navigation';
import { formatMoney } from '@/lib/utils';
import type { Paginator } from '@/types';
import AppShell from '@/Layouts/app-shell';

type Covered = {
    id: number;
    invoice_no: string | null;
    month: string;
    year: number;
    student: string | null;
    amount: number;
    refunded_amount: number;
};

type Payment = {
    id: number;
    payment_no: string | null;
    amount: number;
    net_amount: number;
    refunded_amount: number;
    method: string;
    reference: string | null;
    status: 'pending' | 'paid' | 'failed' | 'refunded' | 'partially_refunded';
    paid_at: string | null;
    refunded_at: string | null;
    refund_reason: string | null;
    stripe_session_id: string | null;
    student: { id: number; name: string; class: string } | null;
    user: { id: number; name: string; email: string } | null;
    covered: Covered[];
    refunds: Array<{ id: number; amount: number; reason: string | null; refunded_at: string | null }>;
};

type OutstandingInvoice = {
    id: number;
    invoice_no: string | null;
    month: string;
    year: number;
    student: string | null;
    parent_id: number | null;
    balance: number;
};

export default function Transactions({
    payments,
    signals,
    stripeConfigured,
    paymentMethods,
    parents,
    outstandingInvoices,
    filters,
    years,
}: {
    payments: Paginator<Payment>;
    signals: { collected: number; refunded: number; paid_count: number; refunded_count: number };
    stripeConfigured: boolean;
    paymentMethods: Record<string, string>;
    parents: Array<{ id: number; name: string; email: string }>;
    outstandingInvoices: OutstandingInvoice[];
    filters: { status: string; method: string; year: number; search: string };
    years: number[];
}) {
    const { t } = useI18n();
    const [target, setTarget] = useState<Payment | null>(null);
    const [payOpen, setPayOpen] = useState(false);
    const [selectedInvoices, setSelectedInvoices] = useState<number[]>([]);

    const refundForm = useForm({ amount: '', reason: '' });
    const payForm = useForm({
        user_id: '',
        amount: '',
        method: 'cash',
        reference: '',
        paid_at: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    const [search, setSearch] = useServerSearch(filters.search, (value) => visit({ search: value }));

    const visit = (params: Record<string, string | number>) =>
        router.get('/admin/transactions', { ...filters, ...params }, { preserveState: true, preserveScroll: true, replace: true });

    const openDetail = (payment: Payment) => {
        refundForm.setData({ amount: payment.net_amount.toFixed(2), reason: '' });
        refundForm.clearErrors();
        setTarget(payment);
    };

    const openPayment = () => {
        payForm.reset();
        payForm.clearErrors();
        setSelectedInvoices([]);
        setPayOpen(true);
    };

    const parentInvoices = outstandingInvoices.filter(
        (invoice) => payForm.data.user_id && invoice.parent_id === Number(payForm.data.user_id),
    );

    const toggleInvoice = (id: number) =>
        setSelectedInvoices((current) =>
            current.includes(id) ? current.filter((value) => value !== id) : [...current, id],
        );

    const selectedTotal = parentInvoices
        .filter((invoice) => selectedInvoices.includes(invoice.id))
        .reduce((sum, invoice) => sum + invoice.balance, 0);

    const submitPayment = () => {
        payForm.transform((data) => {
            const amount = data.amount !== ''
                ? data.amount
                : selectedInvoices.length > 0
                  ? String(selectedTotal)
                  : '';

            return {
                ...data,
                amount,
                invoice_ids: selectedInvoices,
            };
        });

        payForm.post(route('admin.transactions.store'), {
            preserveScroll: true,
            onSuccess: () => setPayOpen(false),
        });
    };

    const submitRefund = () => {
        if (!target) {
            return;
        }

        if (!['paid', 'partially_refunded'].includes(target.status) || (target.method === 'stripe' && !stripeConfigured)) {
            setTarget(null);

            return;
        }

        refundForm.post(route('admin.transactions.refund', target.id), {
            preserveScroll: true,
            onSuccess: () => setTarget(null),
        });
    };

    const variant = (status: Payment['status']) =>
        status === 'paid' || status === 'partially_refunded'
            ? 'paid'
            : status === 'pending'
              ? 'pending'
              : status === 'failed'
                ? 'rejected'
                : 'neutral';

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <PageHeader title={t('transactions')} description={t('transactions_desc')}>
                <Button onClick={openPayment} className="gap-1.5">
                    <Plus className="size-4" />
                    {t('finance.record_payment')}
                </Button>
            </PageHeader>

            {!stripeConfigured && (
                <div className="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <p className="font-medium">{t('stripe_not_configured')}</p>
                    <p className="text-xs">{t('stripe_not_configured_desc')}</p>
                </div>
            )}

            <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <StatCard label={t('finance.collected')} value={formatMoney(signals.collected)} icon={CreditCard} />
                <StatCard label={t('finance.refunded')} value={formatMoney(signals.refunded)} icon={RotateCcw} />
                <StatCard label={t('finance.paid')} value={signals.paid_count} icon={CreditCard} />
            </div>

            <Card className="overflow-hidden rounded-2xl border-0 shadow-sm">
                <div className="flex flex-wrap items-center gap-2 border-b px-4 py-3">
                    <Select value={String(filters.year)} onValueChange={(value) => visit({ year: value })}>
                        <SelectTrigger className="w-28"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {years.map((year) => <SelectItem key={year} value={String(year)}>{year}</SelectItem>)}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.status || '__all'}
                        onValueChange={(value) => visit({ status: value === '__all' ? '' : value })}
                    >
                        <SelectTrigger className="w-40"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all">{t('status_all')}</SelectItem>
                            {['pending', 'paid', 'failed', 'refunded', 'partially_refunded'].map((status) => (
                                <SelectItem key={status} value={status}>{t(`finance.${status}`)}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.method || '__all'}
                        onValueChange={(value) => visit({ method: value === '__all' ? '' : value })}
                    >
                        <SelectTrigger className="w-44"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all">{t('all')}</SelectItem>
                            {Object.entries(paymentMethods).map(([value, label]) => (
                                <SelectItem key={value} value={value}>{label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <div className="relative w-full min-w-48 flex-1 sm:w-auto">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('search_students')} className="pl-9" />
                    </div>
                </div>

                {payments.data.length === 0 ? (
                    <EmptyState icon={CreditCard} title={t('finance.no_payments')} />
                ) : (
                    <>
                        <div className="divide-y">
                            {payments.data.map((payment) => (
                                <button
                                    key={payment.id}
                                    type="button"
                                    onClick={() => openDetail(payment)}
                                    className="flex w-full flex-wrap items-center justify-between gap-2 px-4 py-3 text-left transition-colors hover:bg-muted/50"
                                >
                                    <div className="min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                            {payment.payment_no}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                {payment.student?.name ?? payment.user?.name ?? '—'}
                                            </span>
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {payment.paid_at ? formatDate(payment.paid_at) : '—'}
                                            {' · '}
                                            {t(`finance.methods.${payment.method}`)}
                                            {payment.reference ? ` · ${payment.reference}` : ''}
                                            {payment.covered.length > 0 ? ` · ${payment.covered.length} ${t('finance.invoices').toLowerCase()}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="text-sm font-semibold">{formatMoney(payment.net_amount)}</span>
                                        <StatusBadge status={variant(payment.status)} label={t(`finance.${payment.status}`)} />
                                    </div>
                                </button>
                            ))}
                        </div>
                        <Pagination links={payments.links} from={payments.from} to={payments.to} total={payments.total} />
                    </>
                )}
            </Card>

            <FormDialog
                open={payOpen}
                onOpenChange={setPayOpen}
                title={t('finance.record_payment')}
                onSubmit={submitPayment}
                submitLabel={t('save')}
                processing={payForm.processing}
                maxWidth="max-w-2xl"
            >
                <FormField label={t('parent')} error={payForm.errors.user_id}>
                    <Select
                        value={payForm.data.user_id}
                        onValueChange={(value) => {
                            payForm.setData('user_id', value);
                            setSelectedInvoices([]);
                        }}
                    >
                        <SelectTrigger><SelectValue placeholder={t('parent')} /></SelectTrigger>
                        <SelectContent>
                            {parents.map((parent) => (
                                <SelectItem key={parent.id} value={String(parent.id)}>{parent.name} · {parent.email}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>

                {payForm.data.user_id && (
                    <div className="rounded-xl border p-3">
                        <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                            {t('finance.choose_invoices')}
                        </p>
                        {parentInvoices.length === 0 ? (
                            <p className="text-xs text-muted-foreground">{t('finance.no_invoices')}</p>
                        ) : (
                            <div className="max-h-48 space-y-1 overflow-y-auto">
                                {parentInvoices.map((invoice) => (
                                    <label key={invoice.id} className="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-xs hover:bg-muted/60">
                                        <span className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                className="size-4 accent-primary"
                                                checked={selectedInvoices.includes(invoice.id)}
                                                onChange={() => toggleInvoice(invoice.id)}
                                            />
                                            <span>
                                                {invoice.student} · {invoice.month} {invoice.year}
                                            </span>
                                        </span>
                                        <span className="font-medium">RM {invoice.balance.toFixed(2)}</span>
                                    </label>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                <FormGrid>
                    <FormField label={`${t('amount')} (RM)`} error={payForm.errors.amount}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0.01"
                            value={payForm.data.amount || (selectedInvoices.length > 0 ? selectedTotal.toFixed(2) : '')}
                            onChange={(e) => payForm.setData('amount', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.payment_method')} error={payForm.errors.method}>
                        <Select value={payForm.data.method} onValueChange={(value) => payForm.setData('method', value)}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                {Object.entries(paymentMethods).map(([value, label]) => (
                                    <SelectItem key={value} value={value}>{label}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField label={t('finance.reference')} error={payForm.errors.reference}>
                        <Input value={payForm.data.reference} onChange={(e) => payForm.setData('reference', e.target.value)} />
                    </FormField>
                    <FormField label={t('date')} error={payForm.errors.paid_at}>
                        <Input type="date" value={payForm.data.paid_at} onChange={(e) => payForm.setData('paid_at', e.target.value)} />
                    </FormField>
                </FormGrid>
                <FormField label={t('notes')} error={payForm.errors.notes}>
                    <Textarea rows={2} value={payForm.data.notes} onChange={(e) => payForm.setData('notes', e.target.value)} />
                </FormField>
                <p className="text-[11px] text-muted-foreground">
                    {selectedInvoices.length === 0 ? t('finance.auto_allocate_hint') : `${t('finance.allocations')}: RM ${selectedTotal.toFixed(2)}`}
                </p>
            </FormDialog>

            <FormDialog
                open={target !== null}
                onOpenChange={(open) => !open && setTarget(null)}
                title={`${t('transaction')} ${target?.payment_no ?? ''}`}
                onSubmit={submitRefund}
                submitLabel={target?.status === 'paid' || target?.status === 'partially_refunded' ? t('refund') : t('dismiss')}
                processing={refundForm.processing}
                maxWidth="max-w-lg"
            >
                {target && (
                    <div className="space-y-3 text-sm">
                        <div className="grid grid-cols-2 gap-2">
                            <div>
                                <p className="text-[11px] text-muted-foreground">{t('parent')}</p>
                                <p className="font-medium">{target.user?.name ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-[11px] text-muted-foreground">{t('amount')}</p>
                                <p className="font-medium">{formatMoney(target.amount)}</p>
                            </div>
                            <div>
                                <p className="text-[11px] text-muted-foreground">{t('finance.payment_method')}</p>
                                <p className="font-medium">{t(`finance.methods.${target.method}`)}</p>
                            </div>
                            <div>
                                <p className="text-[11px] text-muted-foreground">{t('finance.refunded')}</p>
                                <p className="font-medium">{formatMoney(target.refunded_amount)}</p>
                            </div>
                        </div>

                        {target.reference && (
                            <p className="text-xs text-muted-foreground">{t('finance.reference')}: {target.reference}</p>
                        )}

                        <div>
                            <p className="mb-1 text-[11px] text-muted-foreground">{t('finance.allocations')}</p>
                            <div className="flex flex-wrap gap-1.5">
                                {target.covered.length > 0 ? target.covered.map((covered) => (
                                    <span key={`${covered.id}-${covered.amount}`} className="rounded-full bg-muted px-2.5 py-1 text-[11px]">
                                        {covered.invoice_no} · {covered.student} · {formatMoney(covered.amount)}
                                    </span>
                                )) : <span className="text-xs text-muted-foreground">—</span>}
                            </div>
                        </div>

                        {target.refunds.length > 0 && (
                            <div className="rounded-xl bg-muted/60 px-3 py-2 text-xs">
                                {target.refunds.map((refund) => (
                                    <p key={refund.id}>
                                        {t('finance.refunded')} {formatMoney(refund.amount)}
                                        {refund.refunded_at ? ` · ${formatDate(refund.refunded_at)}` : ''}
                                        {refund.reason ? ` · ${refund.reason}` : ''}
                                    </p>
                                ))}
                            </div>
                        )}

                        {(target.status === 'paid' || target.status === 'partially_refunded') && (
                            <>
                                {(target.method === 'stripe' && !stripeConfigured) ? (
                                    <p className="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-700">
                                        {t('payments.refund_unavailable')}
                                    </p>
                                ) : (
                                    <>
                                        <FormField label={`${t('finance.refund_amount')} (RM)`} error={refundForm.errors.amount}>
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                max={target.net_amount}
                                                value={refundForm.data.amount}
                                                onChange={(e) => refundForm.setData('amount', e.target.value)}
                                            />
                                        </FormField>
                                        <FormField label={t('finance.refund_reason')} error={refundForm.errors.reason}>
                                            <Input value={refundForm.data.reason} onChange={(e) => refundForm.setData('reason', e.target.value)} />
                                        </FormField>
                                        <p className="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-700">
                                            {t('refund_confirm')}
                                        </p>
                                    </>
                                )}
                            </>
                        )}
                    </div>
                )}
            </FormDialog>
        </AppShell>
    );
}
