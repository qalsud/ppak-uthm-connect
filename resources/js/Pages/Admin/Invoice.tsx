import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Receipt, Trash2, Wallet } from 'lucide-react';
import { useState } from 'react';

import ConfirmDialog from '@/Components/confirm-dialog';
import FormDialog from '@/Components/form-dialog';
import PageHeader from '@/Components/page-header';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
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
import { useI18n } from '@/lib/i18n';
import { adminBottomNav, adminNav } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import AppShell from '@/Layouts/app-shell';

type Item = {
    id: number;
    fee_item_id: number | null;
    kind: 'charge' | 'discount';
    source: string;
    description: string;
    category: string | null;
    quantity: number;
    unit_amount: number;
    total: number;
    reason: string | null;
};

type Invoice = {
    id: number;
    invoice_no: string | null;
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
    overtime_hours: number;
    issued_at: string | null;
    paid_on: string | null;
    notes: string | null;
    student: {
        id: number;
        name: string;
        class: string;
        parent: { id: number; name: string; email: string } | null;
    };
    items: Item[];
    payments: Array<{
        payment_id: number;
        payment_no: string | null;
        method: string | null;
        status: string | null;
        paid_at: string | null;
        reference: string | null;
        amount: number;
        refunded_amount: number;
    }>;
};

export default function Invoice({
    invoice,
    feeItems,
    paymentMethods,
    credits,
}: {
    invoice: Invoice;
    feeItems: Array<{ id: number; name: string; default_amount: string; category: string }>;
    paymentMethods: Record<string, string>;
    credits: Array<{ payment_id: number; payment_no: string | null; available: number }>;
}) {
    const { t } = useI18n();
    const [itemOpen, setItemOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<Item | null>(null);
    const [deleteItem, setDeleteItem] = useState<Item | null>(null);
    const [payOpen, setPayOpen] = useState(false);
    const [voidOpen, setVoidOpen] = useState(false);
    const [creditOpen, setCreditOpen] = useState(false);
    const [prorateOpen, setProrateOpen] = useState(false);
    const [metaOpen, setMetaOpen] = useState(false);

    const creditForm = useForm({ payment_id: '', amount: '' });
    const prorateForm = useForm({ monthly_amount: '', from: '', to: '' });
    const metaForm = useForm({
        billing_year: String(invoice.billing_year),
        billing_month: String(invoice.billing_month),
        due_on: invoice.due_on ?? '',
        notes: invoice.notes ?? '',
    });

    const itemForm = useForm({
        fee_item_id: '',
        kind: 'charge',
        description: '',
        category: '',
        quantity: '1',
        unit_amount: '',
        reason: '',
    });

    const payForm = useForm({
        amount: invoice.balance.toFixed(2),
        method: 'cash',
        reference: '',
        paid_at: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    const voidForm = useForm({ reason: '' });

    const openAdd = () => {
        setEditingItem(null);
        itemForm.setData({
            fee_item_id: '',
            kind: 'charge',
            description: '',
            category: '',
            quantity: '1',
            unit_amount: '',
            reason: '',
        });
        itemForm.clearErrors();
        setItemOpen(true);
    };

    const openEdit = (item: Item) => {
        setEditingItem(item);
        itemForm.setData({
            fee_item_id: item.fee_item_id ? String(item.fee_item_id) : '',
            kind: item.kind,
            description: item.description,
            category: item.category ?? '',
            quantity: String(item.quantity),
            unit_amount: String(item.unit_amount),
            reason: item.reason ?? '',
        });
        itemForm.clearErrors();
        setItemOpen(true);
    };

    const submitItem = () => {
        if (editingItem) {
            itemForm.put(route('admin.payments.items.update', { record: invoice.id, item: editingItem.id }), {
                preserveScroll: true,
                onSuccess: () => setItemOpen(false),
            });

            return;
        }

        itemForm.post(route('admin.payments.items.store', invoice.id), {
            preserveScroll: true,
            onSuccess: () => setItemOpen(false),
        });
    };

    const removeItem = () => {
        if (!deleteItem) {
            return;
        }

        router.delete(route('admin.payments.items.destroy', { record: invoice.id, item: deleteItem.id }), {
            preserveScroll: true,
            onFinish: () => setDeleteItem(null),
        });
    };

    const recordPayment = () => {
        if (!invoice.student.parent) {
            return;
        }

        payForm.transform((data) => ({
            ...data,
            user_id: invoice.student.parent?.id,
            invoice_ids: [invoice.id],
        }));

        payForm.post(route('admin.transactions.store'), {
            preserveScroll: true,
            onSuccess: () => setPayOpen(false),
        });
    };

    const voidInvoice = () =>
        voidForm.post(route('admin.payments.void', invoice.id), {
            preserveScroll: true,
            onFinish: () => setVoidOpen(false),
        });

    const applyCredit = () =>
        creditForm.post(route('admin.payments.apply-credit', invoice.id), {
            preserveScroll: true,
            onSuccess: () => setCreditOpen(false),
        });

    const addProrated = () =>
        prorateForm.post(route('admin.payments.prorate', invoice.id), {
            preserveScroll: true,
            onSuccess: () => setProrateOpen(false),
        });

    const saveMeta = () =>
        metaForm.put(route('admin.payments.update', invoice.id), {
            preserveScroll: true,
            onSuccess: () => setMetaOpen(false),
        });

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <Link href={route('admin.payments.index')} className="mb-3 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                <ArrowLeft className="size-4" />
                {t('invoices')}
            </Link>

            <PageHeader
                title={invoice.invoice_no ?? t('finance.invoice')}
                description={`${invoice.student.name} · ${invoice.student.class} · ${invoice.month} ${invoice.billing_year}`}
            >
                <Badge>{t(`finance.${invoice.status}`)}</Badge>
                <Button variant="outline" onClick={() => setMetaOpen(true)} className="gap-1.5">
                    <Pencil className="size-4" />
                    {t('edit')}
                </Button>
                {['paid', 'partial'].includes(invoice.status) && (
                    <Button asChild variant="outline" className="gap-1.5">
                        <a href={route('admin.payments.receipt', invoice.id)}>
                            <Receipt className="size-4" />
                            {t('view_receipt')}
                        </a>
                    </Button>
                )}
                {invoice.balance > 0 && credits.length > 0 && invoice.status !== 'draft' && (
                    <Button variant="outline" onClick={() => setCreditOpen(true)}>
                        {t('finance.credit')}
                    </Button>
                )}
                {invoice.balance > 0 && invoice.student.parent && invoice.status !== 'draft' && (
                    <Button onClick={() => setPayOpen(true)} className="gap-1.5">
                        <Wallet className="size-4" />
                        {t('finance.record_payment')}
                    </Button>
                )}
                {!['paid', 'void', 'draft'].includes(invoice.status) && invoice.amount_paid <= 0 && (
                    <Button variant="outline" onClick={() => setVoidOpen(true)}>
                        {t('finance.void')}
                    </Button>
                )}
            </PageHeader>

            <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.subtotal')}</p>
                        <p className="text-xl font-bold">RM {invoice.subtotal.toFixed(2)}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.discount')}</p>
                        <p className="text-xl font-bold text-rose-600">
                            {invoice.discount_total > 0 ? '−' : ''}RM {invoice.discount_total.toFixed(2)}
                        </p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.amount_paid')}</p>
                        <p className="text-xl font-bold text-emerald-700">RM {invoice.amount_paid.toFixed(2)}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.balance')}</p>
                        <p className={cn('text-xl font-bold', invoice.balance > 0 ? 'text-amber-700' : 'text-emerald-700')}>
                            RM {invoice.balance.toFixed(2)}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Card className="mb-4 rounded-2xl border-0 shadow-sm">
                <CardHeader className="flex-row items-center justify-between gap-3 pb-2">
                    <CardTitle className="text-base">{t('finance.invoice_items')}</CardTitle>
                    <Button size="sm" variant="outline" onClick={openAdd} className="gap-1.5">
                        <Plus className="size-3.5" />
                        {t('finance.add_item')}
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => setProrateOpen(true)}>
                        {t('finance.add_prorated_item')}
                    </Button>
                </CardHeader>
                <CardContent>
                    <div className="divide-y rounded-xl border">
                        {invoice.items.length === 0 ? (
                            <p className="px-3 py-5 text-center text-sm text-muted-foreground">{t('no_data')}</p>
                        ) : (
                            invoice.items.map((item) => (
                                <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">
                                            {item.description}
                                            {item.kind === 'discount' && (
                                                <span className="ml-1.5 rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-medium text-rose-700">
                                                    {t('finance.discount')}
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-[11px] text-muted-foreground">
                                            {item.category ? `${item.category} · ` : ''}
                                            {item.quantity} × RM {item.unit_amount.toFixed(2)}
                                            {item.reason ? ` · ${item.reason}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className={cn('text-sm font-semibold', item.kind === 'discount' && 'text-rose-600')}>
                                            {item.kind === 'discount' ? '−' : ''}RM {item.total.toFixed(2)}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => openEdit(item)}
                                            className="rounded-md p-1 text-muted-foreground hover:bg-accent"
                                            aria-label={t('edit')}
                                        >
                                            <Pencil className="size-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setDeleteItem(item)}
                                            className="rounded-md p-1 text-destructive hover:bg-accent"
                                            aria-label={t('delete')}
                                        >
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </CardContent>
            </Card>

            <Card className="rounded-2xl border-0 shadow-sm">
                <CardHeader className="pb-2">
                    <CardTitle className="text-base">{t('finance.payment_history')}</CardTitle>
                </CardHeader>
                <CardContent>
                    {invoice.payments.length === 0 ? (
                        <p className="py-5 text-center text-sm text-muted-foreground">{t('finance.no_payments')}</p>
                    ) : (
                        <div className="divide-y rounded-xl border">
                            {invoice.payments.map((payment) => (
                                <div key={`${payment.payment_id}-${payment.amount}`} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm">
                                    <div>
                                        <p className="font-medium">{payment.payment_no}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {payment.paid_at ? formatDate(payment.paid_at) : '—'} · {payment.method ? t(`finance.methods.${payment.method}`) : ''}
                                            {payment.reference ? ` · ${payment.reference}` : ''}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-medium">RM {payment.amount.toFixed(2)}</p>
                                        {payment.refunded_amount > 0 && (
                                            <p className="text-[11px] text-rose-600">
                                                {t('finance.refunded')}: RM {payment.refunded_amount.toFixed(2)}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            <FormDialog
                open={itemOpen}
                onOpenChange={setItemOpen}
                title={editingItem ? t('edit') : t('finance.add_item')}
                onSubmit={submitItem}
                submitLabel={t('save')}
                processing={itemForm.processing}
            >
                {!editingItem && (
                    <FormField label={t('finance.fee_item')} error={itemForm.errors.fee_item_id}>
                        <Select
                            value={itemForm.data.fee_item_id || '__custom'}
                            onValueChange={(value) => {
                                if (value === '__custom') {
                                    itemForm.setData('fee_item_id', '');
                                    return;
                                }

                                const item = feeItems.find((entry) => String(entry.id) === value);
                                itemForm.setData({
                                    ...itemForm.data,
                                    fee_item_id: value,
                                    description: item?.name ?? '',
                                    category: item?.category ?? '',
                                    unit_amount: '',
                                });
                            }}
                        >
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="__custom">{t('finance.custom_item')}</SelectItem>
                                {feeItems.map((item) => (
                                    <SelectItem key={item.id} value={String(item.id)}>{item.name}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                )}
                <FormGrid>
                    <FormField label={t('description')} error={itemForm.errors.description}>
                        <Input value={itemForm.data.description} onChange={(e) => itemForm.setData('description', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.category')} error={itemForm.errors.category}>
                        <Input value={itemForm.data.category} onChange={(e) => itemForm.setData('category', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.quantity')} error={itemForm.errors.quantity}>
                        <Input type="number" step="0.01" min="0.01" value={itemForm.data.quantity} onChange={(e) => itemForm.setData('quantity', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.unit_amount')} error={itemForm.errors.unit_amount}>
                        <Input type="number" step="0.01" min="0" value={itemForm.data.unit_amount} onChange={(e) => itemForm.setData('unit_amount', e.target.value)} />
                    </FormField>
                </FormGrid>
                <FormField label={t('finance.kind')} error={itemForm.errors.kind}>
                    <Select value={itemForm.data.kind} onValueChange={(value) => itemForm.setData('kind', value)}>
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="charge">{t('finance.charge')}</SelectItem>
                            <SelectItem value="discount">{t('finance.discount')}</SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField label={t('finance.reason')} error={itemForm.errors.reason}>
                    <Input value={itemForm.data.reason} onChange={(e) => itemForm.setData('reason', e.target.value)} />
                </FormField>
            </FormDialog>

            <FormDialog
                open={payOpen}
                onOpenChange={setPayOpen}
                title={t('finance.record_payment')}
                description={`${invoice.student.name} · ${invoice.invoice_no}`}
                onSubmit={recordPayment}
                submitLabel={t('save')}
                processing={payForm.processing}
            >
                <FormGrid>
                    <FormField label={`${t('amount')} (RM)`} error={payForm.errors.amount}>
                        <Input type="number" step="0.01" min="0.01" max={invoice.balance} value={payForm.data.amount} onChange={(e) => payForm.setData('amount', e.target.value)} />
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
            </FormDialog>

            <FormDialog
                open={voidOpen}
                onOpenChange={setVoidOpen}
                title={t('finance.void')}
                onSubmit={voidInvoice}
                submitLabel={t('finance.void')}
                processing={voidForm.processing}
                destructive
            >
                <FormField label={t('finance.reason')} error={voidForm.errors.reason}>
                    <Textarea rows={3} value={voidForm.data.reason} onChange={(e) => voidForm.setData('reason', e.target.value)} />
                </FormField>
            </FormDialog>

            <FormDialog
                open={metaOpen}
                onOpenChange={setMetaOpen}
                title={t('edit')}
                description={invoice.invoice_no ?? ''}
                onSubmit={saveMeta}
                submitLabel={t('save')}
                processing={metaForm.processing}
                maxWidth="max-w-lg"
            >
                <FormGrid>
                    <FormField label={t('finance.billing_year')} error={metaForm.errors.billing_year}>
                        <Input type="number" value={metaForm.data.billing_year} onChange={(e) => metaForm.setData('billing_year', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.billing_month')} error={metaForm.errors.billing_month}>
                        <Input type="number" min="1" max="12" value={metaForm.data.billing_month} onChange={(e) => metaForm.setData('billing_month', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.due')} error={metaForm.errors.due_on}>
                        <Input type="date" value={metaForm.data.due_on} onChange={(e) => metaForm.setData('due_on', e.target.value)} />
                    </FormField>
                </FormGrid>
                <FormField label={t('notes')} error={metaForm.errors.notes}>
                    <Textarea rows={2} value={metaForm.data.notes} onChange={(e) => metaForm.setData('notes', e.target.value)} />
                </FormField>
            </FormDialog>

            <FormDialog
                open={prorateOpen}
                onOpenChange={setProrateOpen}
                title={t('finance.add_prorated_item')}
                description={`${invoice.student.name} · ${invoice.month} ${invoice.billing_year}`}
                onSubmit={addProrated}
                submitLabel={t('save')}
                processing={prorateForm.processing}
                maxWidth="max-w-lg"
            >
                <FormField label={`${t('monthly_fee')} (RM)`} error={prorateForm.errors.monthly_amount}>
                    <Input
                        type="number"
                        step="0.01"
                        min="0"
                        value={prorateForm.data.monthly_amount}
                        onChange={(e) => prorateForm.setData('monthly_amount', e.target.value)}
                    />
                </FormField>
                <FormGrid>
                    <FormField label={t('from')} error={prorateForm.errors.from}>
                        <Input type="date" value={prorateForm.data.from} onChange={(e) => prorateForm.setData('from', e.target.value)} />
                    </FormField>
                    <FormField label={t('to')} error={prorateForm.errors.to}>
                        <Input type="date" value={prorateForm.data.to} onChange={(e) => prorateForm.setData('to', e.target.value)} />
                    </FormField>
                </FormGrid>
                <p className="text-[11px] text-muted-foreground">{t('finance.proration_hint')}</p>
            </FormDialog>

            <FormDialog
                open={creditOpen}
                onOpenChange={setCreditOpen}
                title={t('finance.credit')}
                description={`${invoice.student.name} · ${invoice.invoice_no}`}
                onSubmit={applyCredit}
                submitLabel={t('save')}
                processing={creditForm.processing}
                maxWidth="max-w-lg"
            >
                <FormField label={t('finance.payment_no')} error={creditForm.errors.payment_id}>
                    <Select
                        value={creditForm.data.payment_id}
                        onValueChange={(value) => {
                            const credit = credits.find((entry) => String(entry.payment_id) === value);
                            creditForm.setData({
                                payment_id: value,
                                amount: credit ? Math.min(credit.available, invoice.balance).toFixed(2) : '',
                            });
                        }}
                    >
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {credits.map((credit) => (
                                <SelectItem key={credit.payment_id} value={String(credit.payment_id)}>
                                    {credit.payment_no} · RM {credit.available.toFixed(2)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField label={`${t('amount')} (RM)`} error={creditForm.errors.amount}>
                    <Input
                        type="number"
                        step="0.01"
                        min="0.01"
                        max={invoice.balance}
                        value={creditForm.data.amount}
                        onChange={(e) => creditForm.setData('amount', e.target.value)}
                    />
                </FormField>
            </FormDialog>

            <ConfirmDialog
                open={deleteItem !== null}
                onOpenChange={(open) => !open && setDeleteItem(null)}
                title={t('delete')}
                description={deleteItem?.description}
                confirmLabel={t('delete')}
                onConfirm={removeItem}
            />
        </AppShell>
    );
}
