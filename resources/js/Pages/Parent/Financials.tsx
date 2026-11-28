import { router } from '@inertiajs/react';
import { ChevronDown, CreditCard, Download, FileText, Receipt, Wallet } from 'lucide-react';
import { useState } from 'react';

import EmptyState from '@/Components/empty-state';
import FilterTabs from '@/Components/filter-tabs';
import PageHeader from '@/Components/page-header';
import StatusBadge from '@/Components/status-badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { formatDate } from '@/lib/date';
import { useI18n } from '@/lib/i18n';
import { useClassLabel as useClassLabelHook } from '@/lib/lists';
import { parentBottomNav, parentNav } from '@/lib/navigation';
import { cn, formatMoney } from '@/lib/utils';
import AppShell from '@/Layouts/app-shell';

type Child = { id: number; name: string; class: string };

type Item = {
    id: number;
    kind: 'charge' | 'discount';
    description: string;
    category: string | null;
    quantity: number;
    unit_amount: number;
    total: number;
};

type Invoice = {
    id: number;
    invoice_no: string | null;
    student_id: number;
    billing_year: number;
    billing_month: number;
    month: string;
    due_on: string | null;
    status: string;
    subtotal: number;
    discount_total: number;
    amount: number;
    amount_paid: number;
    balance: number;
    paid_on: string | null;
    overdue: boolean;
    items: Item[];
    payments: Array<{
        payment_no: string | null;
        method: string | null;
        status: string | null;
        paid_at: string | null;
        amount: number;
        refunded_amount: number;
    }>;
};

type Payment = {
    id: number;
    payment_no: string | null;
    amount: number;
    net_amount: number;
    refunded_amount: number;
    method: string;
    status: string;
    reference: string | null;
    paid_at: string | null;
    invoices: Array<{
        invoice_id: number | null;
        invoice_no: string | null;
        student: string | null;
        month: string | null;
        year: number | null;
        amount: number;
        refunded_amount: number;
    }>;
    refunds: Array<{ amount: number; reason: string | null; refunded_at: string | null }>;
};

export default function ParentFinancials({
    children,
    invoices,
    payments,
    summary,
    filters,
    years,
}: {
    children: Child[];
    invoices: Invoice[];
    payments: Payment[];
    summary: {
        outstanding: number;
        outstanding_count: number;
        selected_year_billed: number;
        selected_year_paid: number;
        selected_year_refunded: number;
        credit: number;
    };
    filters: { year: number };
    years: number[];
}) {
    const { t } = useI18n();
    const classLabel = useClassLabelHook();
    const [tab, setTab] = useState<'invoices' | 'payments' | 'statement'>('invoices');
    const [expanded, setExpanded] = useState<number[]>([]);
    const [selected, setSelected] = useState<number[]>([]);
    const [paying, setPaying] = useState(false);

    const outstandingInvoices = invoices.filter((invoice) => invoice.balance > 0);
    const selectedInvoices = invoices.filter((invoice) => selected.includes(invoice.id) && invoice.balance > 0);
    const selectedTotal = selectedInvoices.reduce((sum, invoice) => sum + invoice.balance, 0);

    const toggleInvoice = (id: number) =>
        setSelected((current) => (current.includes(id) ? current.filter((value) => value !== id) : [...current, id]));

    const toggleExpanded = (id: number) =>
        setExpanded((current) => (current.includes(id) ? current.filter((value) => value !== id) : [...current, id]));

    const pay = (ids: number[]) => {
        if (ids.length === 0) {
            return;
        }

        setPaying(true);
        router.post(
            route('parent.payments.checkout'),
            { invoice_ids: ids },
            { preserveScroll: true, onFinish: () => setPaying(false) },
        );
    };

    const statusVariant = (status: string) =>
        status === 'paid' ? 'paid' : status === 'partial' ? 'pending' : status === 'void' ? 'rejected' : 'unpaid';

    return (
        <AppShell nav={parentNav} bottomNav={parentBottomNav} title={t('parent')}>
            <PageHeader
                title={t('financials')}
                description={t('finance.statement_for').replace(':year', String(filters.year))}
            >
                <Select
                    value={String(filters.year)}
                    onValueChange={(value) => router.get('/parent/financials', { year: value }, { preserveScroll: true })}
                >
                    <SelectTrigger className="w-28"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        {years.map((year) => <SelectItem key={year} value={String(year)}>{year}</SelectItem>)}
                    </SelectContent>
                </Select>
            </PageHeader>

            <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.outstanding')}</p>
                        <p className={cn('text-xl font-bold', summary.outstanding > 0 ? 'text-amber-700' : 'text-emerald-700')}>
                            {formatMoney(summary.outstanding)}
                        </p>
                        <p className="text-[11px] text-muted-foreground">{summary.outstanding_count} {t('finance.invoices').toLowerCase()}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.billed')}</p>
                        <p className="text-xl font-bold">{formatMoney(summary.selected_year_billed)}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.paid')}</p>
                        <p className="text-xl font-bold text-emerald-700">{formatMoney(summary.selected_year_paid)}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.credit')}</p>
                        <p className="text-xl font-bold">{formatMoney(summary.credit)}</p>
                    </CardContent>
                </Card>
            </div>

            <FilterTabs
                value={tab}
                onChange={(value) => setTab(value as typeof tab)}
                tabs={[
                    { value: 'invoices', label: t('finance.invoices'), count: outstandingInvoices.length },
                    { value: 'payments', label: t('finance.payment_history'), count: payments.length },
                    { value: 'statement', label: t('finance.statement') },
                ]}
            />

            {tab === 'invoices' && (
                <div className="space-y-4">
                    {summary.outstanding > 0 && (
                        <Card className="rounded-2xl border-0 bg-primary/5 shadow-none">
                            <CardContent className="flex flex-wrap items-center justify-between gap-3 pt-5">
                                <div>
                                    <p className="text-sm font-semibold">{t('finance.pay_all')}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {outstandingInvoices.length} {t('finance.invoices').toLowerCase()} · {formatMoney(summary.outstanding)}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {selected.length > 0 && (
                                        <Button
                                            variant="outline"
                                            onClick={() => pay(selectedInvoices.map((invoice) => invoice.id))}
                                            disabled={paying}
                                        >
                                            {t('finance.pay_selected')} · {formatMoney(selectedTotal)}
                                        </Button>
                                    )}
                                    <Button
                                        onClick={() => pay(outstandingInvoices.map((invoice) => invoice.id))}
                                        disabled={paying}
                                        className="gap-1.5"
                                    >
                                        <CreditCard className="size-4" />
                                        {paying ? t('redirecting') : t('finance.pay_all')}
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {children.length === 0 ? (
                        <Card className="rounded-2xl border-0 shadow-sm">
                            <EmptyState icon={Wallet} title={t('no_data')} />
                        </Card>
                    ) : (
                        children.map((child) => {
                            const childInvoices = invoices.filter((invoice) => invoice.student_id === child.id);

                            if (childInvoices.length === 0) {
                                return null;
                            }

                            return (
                                <Card key={child.id} className="rounded-2xl border-0 shadow-sm">
                                    <CardHeader className="pb-2">
                                        <CardTitle className="flex items-center justify-between gap-2 text-base">
                                            <span>{child.name}</span>
                                            <span className="text-xs font-normal text-muted-foreground">{classLabel(child.class)}</span>
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="divide-y rounded-xl border">
                                            {childInvoices.map((invoice) => (
                                                <div key={invoice.id}>
                                                    <div className="flex flex-wrap items-center justify-between gap-3 px-3 py-3">
                                                        <div className="flex min-w-0 items-start gap-2.5">
                                                            {invoice.balance > 0 && (
                                                                <input
                                                                    type="checkbox"
                                                                    className="mt-1 size-4 accent-primary"
                                                                    checked={selected.includes(invoice.id)}
                                                                    onChange={() => toggleInvoice(invoice.id)}
                                                                    aria-label={invoice.invoice_no ?? invoice.month}
                                                                />
                                                            )}
                                                            <div className="min-w-0">
                                                                <p className="text-sm font-medium">
                                                                    {invoice.month} {invoice.billing_year}
                                                                    {invoice.overdue && (
                                                                        <span className="ml-1.5 rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-medium text-rose-700">
                                                                            {t('finance.overdue')}
                                                                        </span>
                                                                    )}
                                                                </p>
                                                                <p className="text-[11px] text-muted-foreground">
                                                                    {invoice.invoice_no} · {t('finance.due')} {invoice.due_on ? formatDate(invoice.due_on) : '—'}
                                                                    {invoice.paid_on ? ` · ${t('finance.paid')} ${formatDate(invoice.paid_on)}` : ''}
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <div className="flex items-center gap-2">
                                                            <div className="text-right">
                                                                <p className="text-sm font-semibold">{formatMoney(invoice.amount)}</p>
                                                                {invoice.balance > 0 && (
                                                                    <p className="text-[11px] text-amber-700">{t('finance.balance')} {formatMoney(invoice.balance)}</p>
                                                                )}
                                                            </div>
                                                            <StatusBadge status={statusVariant(invoice.status)} label={t(`finance.${invoice.status}`)} />
                                                            {['paid', 'partial'].includes(invoice.status) && (
                                                                <a
                                                                    href={route('parent.financials.receipt', invoice.id)}
                                                                    className="rounded-md p-1 text-muted-foreground hover:bg-accent"
                                                                    aria-label={t('view_receipt')}
                                                                >
                                                                    <Download className="size-4" />
                                                                </a>
                                                            )}
                                                            <button
                                                                type="button"
                                                                onClick={() => toggleExpanded(invoice.id)}
                                                                className="rounded-md p-1 text-muted-foreground hover:bg-accent"
                                                                aria-label={t('finance.items')}
                                                            >
                                                                <ChevronDown className={cn('size-4 transition-transform', expanded.includes(invoice.id) && 'rotate-180')} />
                                                            </button>
                                                        </div>
                                                    </div>

                                                    {expanded.includes(invoice.id) && (
                                                        <div className="space-y-1 border-t bg-muted/20 px-3 py-2">
                                                            {invoice.items.length === 0 ? (
                                                                <p className="text-xs text-muted-foreground">{t('no_data')}</p>
                                                            ) : invoice.items.map((item) => (
                                                                <div key={item.id} className="flex items-center justify-between gap-2 text-xs">
                                                                    <span className={cn('text-muted-foreground', item.kind === 'discount' && 'text-rose-600')}>
                                                                        {item.description} {item.quantity !== 1 ? `Ã— ${item.quantity}` : ''}
                                                                    </span>
                                                                    <span className={cn('font-medium', item.kind === 'discount' && 'text-rose-600')}>
                                                                        {item.kind === 'discount' ? '−' : ''}{formatMoney(item.total)}
                                                                    </span>
                                                                </div>
                                                            ))}
                                                            {invoice.payments.length > 0 && (
                                                                <div className="mt-2 border-t pt-2">
                                                                    <p className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                                                        {t('finance.payment_history')}
                                                                    </p>
                                                                    {invoice.payments.map((payment) => (
                                                                        <div key={`${payment.payment_no}-${payment.amount}`} className="flex justify-between gap-2 text-xs">
                                                                            <span className="text-muted-foreground">
                                                                                {payment.payment_no} · {payment.paid_at ? formatDate(payment.paid_at) : ''}
                                                                            </span>
                                                                            <span>{formatMoney(payment.amount - payment.refunded_amount)}</span>
                                                                        </div>
                                                                    ))}
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })
                    )}

                    {invoices.length === 0 && (
                        <Card className="rounded-2xl border-0 shadow-sm">
                            <EmptyState icon={FileText} title={t('finance.no_invoices')} />
                        </Card>
                    )}
                </div>
            )}

            {tab === 'payments' && (
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">{t('finance.payment_history')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {payments.length === 0 ? (
                            <EmptyState icon={Receipt} title={t('finance.no_payments')} />
                        ) : (
                            <div className="divide-y rounded-xl border">
                                {payments.map((payment) => (
                                    <div key={payment.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-3">
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium">{payment.payment_no}</p>
                                            <p className="text-[11px] text-muted-foreground">
                                                {payment.paid_at ? formatDate(payment.paid_at) : '—'} · {t(`finance.methods.${payment.method}`)}
                                                {payment.reference ? ` · ${payment.reference}` : ''}
                                            </p>
                                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                {payment.invoices.map((invoice) => `${invoice.student ?? ''} ${invoice.month ?? ''} ${invoice.year ?? ''}`.trim()).join(', ')}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="text-right">
                                                <p className="text-sm font-semibold">{formatMoney(payment.net_amount)}</p>
                                                {payment.refunded_amount > 0 && (
                                                    <p className="text-[11px] text-rose-600">
                                                        {t('finance.refunded')} {formatMoney(payment.refunded_amount)}
                                                    </p>
                                                )}
                                            </div>
                                            <StatusBadge status={statusVariant(payment.status)} label={t(`finance.${payment.status}`)} />
                                            {['paid', 'partially_refunded'].includes(payment.status) && (
                                                <a
                                                    href={route('parent.payments.receipt', payment.id)}
                                                    className="rounded-md p-1 text-muted-foreground hover:bg-accent"
                                                    aria-label={t('view_receipt')}
                                                >
                                                    <Download className="size-4" />
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}

            {tab === 'statement' && (
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                        <FileText className="size-8 text-primary" />
                        <p className="text-sm font-medium">{t('finance.statement_for').replace(':year', String(filters.year))}</p>
                        <p className="max-w-md text-xs text-muted-foreground">{t('finance.statement_hint')}</p>
                        <Button asChild className="gap-1.5">
                            <a href={route('parent.financials.statement', { year: filters.year })}>
                                <Download className="size-4" />
                                {t('finance.download_statement')}
                            </a>
                        </Button>
                    </CardContent>
                </Card>
            )}
        </AppShell>
    );
}
