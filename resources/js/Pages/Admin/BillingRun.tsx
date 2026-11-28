import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Plus, Send, Trash2, XCircle } from 'lucide-react';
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
    student: { id: number | null; name: string | null; class: string | null };
    status: string;
    amount: number;
    balance: number;
    items: Item[];
};

type Run = {
    id: number;
    billing_year: number;
    billing_month: number;
    month: string;
    due_on: string | null;
    status: 'draft' | 'published' | 'cancelled';
    class: string | null;
    centre: string | null;
    creator: string | null;
    notes: string | null;
    published_at: string | null;
    invoices: Invoice[];
};

export default function BillingRun({
    run,
    feeItems,
    summary,
}: {
    run: Run;
    feeItems: Array<{ id: number; name: string; default_amount: string; category: string }>;
    summary: { invoices: number; total: number };
}) {
    const { t } = useI18n();
    const [selected, setSelected] = useState<number[]>([]);
    const [bulkItem, setBulkItem] = useState('');
    const [itemTarget, setItemTarget] = useState<Invoice | null>(null);
    const [editingItem, setEditingItem] = useState<{ invoice: Invoice; item: Item } | null>(null);
    const [deleteItem, setDeleteItem] = useState<{ invoice: Invoice; item: Item } | null>(null);
    const [removeInvoice, setRemoveInvoice] = useState<Invoice | null>(null);
    const [publishOpen, setPublishOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);

    const itemForm = useForm({
        fee_item_id: '',
        kind: 'charge',
        description: '',
        category: '',
        quantity: '1',
        unit_amount: '',
        reason: '',
    });

    const openAdd = (invoice: Invoice) => {
        setItemTarget(invoice);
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
    };

    const openEdit = (invoice: Invoice, item: Item) => {
        setItemTarget(null);
        setEditingItem({ invoice, item });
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
    };

    const submitItem = () => {
        if (editingItem) {
            itemForm.put(
                route('admin.billing-runs.items.update', {
                    run: run.id,
                    invoice: editingItem.invoice.id,
                    item: editingItem.item.id,
                }),
                {
                    preserveScroll: true,
                    onSuccess: () => setEditingItem(null),
                },
            );

            return;
        }

        if (!itemTarget) {
            return;
        }

        itemForm.post(
            route('admin.billing-runs.items.store', {
                run: run.id,
                invoice: itemTarget.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => setItemTarget(null),
            },
        );
    };

    const toggle = (id: number) =>
        setSelected((current) =>
            current.includes(id) ? current.filter((value) => value !== id) : [...current, id],
        );

    const allSelected = run.invoices.length > 0 && selected.length === run.invoices.length;

    const bulk = (action: 'add' | 'remove') => {
        if (!bulkItem || selected.length === 0) {
            return;
        }

        router.post(
            route('admin.billing-runs.bulk-items', run.id),
            { action, fee_item_id: bulkItem, invoice_ids: selected },
            { preserveScroll: true, onSuccess: () => setSelected([]) },
        );
    };

    const publish = () =>
        router.post(route('admin.billing-runs.publish', run.id), {}, {
            preserveScroll: true,
            onFinish: () => setPublishOpen(false),
        });

    const cancel = () =>
        router.post(route('admin.billing-runs.cancel', run.id), {}, {
            onFinish: () => setCancelOpen(false),
        });

    const removeItem = () => {
        if (!deleteItem) {
            return;
        }

        router.delete(
            route('admin.billing-runs.items.destroy', {
                run: run.id,
                invoice: deleteItem.invoice.id,
                item: deleteItem.item.id,
            }),
            { preserveScroll: true, onFinish: () => setDeleteItem(null) },
        );
    };

    const removeSelectedInvoice = () => {
        if (!removeInvoice) {
            return;
        }

        router.delete(
            route('admin.billing-runs.invoices.destroy', {
                run: run.id,
                invoice: removeInvoice.id,
            }),
            { preserveScroll: true, onFinish: () => setRemoveInvoice(null) },
        );
    };

    const isDraft = run.status === 'draft';

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <Link href={route('admin.billing-runs.index')} className="mb-3 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                <ArrowLeft className="size-4" />
                {t('finance.billing_runs')}
            </Link>

            <PageHeader
                title={`${run.month} ${run.billing_year}`}
                description={`${run.centre ?? t('all_centres')} · ${run.class ?? t('all_classes')} · ${run.due_on ? `${t('finance.due')} ${formatDate(run.due_on)}` : ''}`}
            >
                <Badge variant={run.status === 'published' ? 'default' : run.status === 'draft' ? 'secondary' : 'outline'}>
                    {t(`finance.${run.status}`)}
                </Badge>
                {isDraft && (
                    <>
                        <Button variant="outline" onClick={() => setCancelOpen(true)} className="gap-1.5">
                            <XCircle className="size-4" />
                            {t('finance.cancel_run')}
                        </Button>
                        <Button onClick={() => setPublishOpen(true)} className="gap-1.5">
                            <Send className="size-4" />
                            {t('finance.publish')}
                        </Button>
                    </>
                )}
            </PageHeader>

            <div className="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.invoices')}</p>
                        <p className="text-2xl font-bold">{summary.invoices}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('finance.total')}</p>
                        <p className="text-2xl font-bold">RM {summary.total.toFixed(2)}</p>
                    </CardContent>
                </Card>
                <Card className="rounded-2xl border-0 shadow-sm">
                    <CardContent className="pt-5">
                        <p className="text-xs text-muted-foreground">{t('status')}</p>
                        <p className="text-2xl font-bold capitalize">{t(`finance.${run.status}`)}</p>
                    </CardContent>
                </Card>
            </div>

            {isDraft && run.invoices.length > 0 && (
                <Card className="mb-5 rounded-2xl border-0 shadow-sm">
                    <CardContent className="flex flex-wrap items-end gap-2 pt-5">
                        <div className="w-56">
                            <Select value={bulkItem} onValueChange={setBulkItem}>
                                <SelectTrigger><SelectValue placeholder={t('finance.fee_item')} /></SelectTrigger>
                                <SelectContent>
                                    {feeItems.map((item) => (
                                        <SelectItem key={item.id} value={String(item.id)}>
                                            {item.name} · RM {Number(item.default_amount).toFixed(2)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <Button variant="outline" onClick={() => bulk('add')} disabled={!bulkItem || selected.length === 0}>
                            {t('finance.add_to_all')}
                        </Button>
                        <Button variant="outline" onClick={() => bulk('remove')} disabled={!bulkItem || selected.length === 0}>
                            {t('finance.remove_from_all')}
                        </Button>
                        <Button
                            variant="ghost"
                            onClick={() => setSelected(allSelected ? [] : run.invoices.map((invoice) => invoice.id))}
                        >
                            {allSelected ? t('clear') : t('finance.select_all')}
                        </Button>
                    </CardContent>
                </Card>
            )}

            <div className="space-y-3">
                {run.invoices.map((invoice) => (
                    <Card key={invoice.id} className="rounded-2xl border-0 shadow-sm">
                        <CardHeader className="flex-row items-start justify-between gap-3 pb-2">
                            <div className="flex min-w-0 items-start gap-3">
                                {isDraft && (
                                    <input
                                        type="checkbox"
                                        className="mt-1 size-4 accent-primary"
                                        checked={selected.includes(invoice.id)}
                                        onChange={() => toggle(invoice.id)}
                                        aria-label={invoice.student.name ?? ''}
                                    />
                                )}
                                <div className="min-w-0">
                                    <CardTitle className="text-base">{invoice.student.name ?? '—'}</CardTitle>
                                    <p className="text-xs text-muted-foreground">
                                        {invoice.invoice_no ?? t('finance.draft')} · {invoice.student.class}
                                    </p>
                                </div>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <div className="text-right">
                                    <p className="text-sm font-bold">RM {invoice.amount.toFixed(2)}</p>
                                    <p className="text-[11px] text-muted-foreground">
                                        {t('finance.balance')}: RM {invoice.balance.toFixed(2)}
                                    </p>
                                </div>
                                {isDraft && (
                                    <button
                                        type="button"
                                        onClick={() => setRemoveInvoice(invoice)}
                                        className="rounded-md p-1 text-destructive hover:bg-accent"
                                        aria-label={t('delete')}
                                    >
                                        <Trash2 className="size-4" />
                                    </button>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <div className="divide-y rounded-xl border">
                                {invoice.items.length === 0 ? (
                                    <p className="px-3 py-4 text-center text-xs text-muted-foreground">{t('no_data')}</p>
                                ) : (
                                    invoice.items.map((item) => (
                                        <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                            <div className="min-w-0">
                                                <p className="text-sm">
                                                    {item.description}
                                                    {item.kind === 'discount' && (
                                                        <span className="ml-1.5 rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-medium text-rose-700">
                                                            {t('finance.discount')}
                                                        </span>
                                                    )}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    {item.quantity} × RM {item.unit_amount.toFixed(2)}
                                                    {item.reason ? ` · ${item.reason}` : ''}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <span className={cn('text-sm font-medium', item.kind === 'discount' && 'text-rose-600')}>
                                                    {item.kind === 'discount' ? '−' : ''}RM {item.total.toFixed(2)}
                                                </span>
                                                {isDraft && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => openEdit(invoice, item)}
                                                            className="rounded-md p-1 text-muted-foreground hover:bg-accent"
                                                            aria-label={t('edit')}
                                                        >
                                                            <CheckCircle2 className="size-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => setDeleteItem({ invoice, item })}
                                                            className="rounded-md p-1 text-destructive hover:bg-accent"
                                                            aria-label={t('delete')}
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>

                            {isDraft && (
                                <Button size="sm" variant="outline" className="gap-1.5" onClick={() => openAdd(invoice)}>
                                    <Plus className="size-3.5" />
                                    {t('finance.add_item')}
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>

            <FormDialog
                open={itemTarget !== null || editingItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setItemTarget(null);
                        setEditingItem(null);
                    }
                }}
                title={editingItem ? t('edit') : t('finance.add_item')}
                description={itemTarget?.student.name ?? editingItem?.invoice.student.name ?? ''}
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
                        <Input
                            value={itemForm.data.description}
                            onChange={(e) => itemForm.setData('description', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.category')} error={itemForm.errors.category}>
                        <Input
                            value={itemForm.data.category}
                            onChange={(e) => itemForm.setData('category', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.quantity')} error={itemForm.errors.quantity}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0.01"
                            value={itemForm.data.quantity}
                            onChange={(e) => itemForm.setData('quantity', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.unit_amount')} error={itemForm.errors.unit_amount}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={itemForm.data.unit_amount}
                            onChange={(e) => itemForm.setData('unit_amount', e.target.value)}
                        />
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
                    <Textarea
                        rows={2}
                        value={itemForm.data.reason}
                        onChange={(e) => itemForm.setData('reason', e.target.value)}
                    />
                </FormField>
            </FormDialog>

            <ConfirmDialog
                open={publishOpen}
                onOpenChange={setPublishOpen}
                title={t('finance.publish')}
                description={t('finance.publish_confirm')}
                confirmLabel={t('finance.publish')}
                onConfirm={publish}
            />

            <ConfirmDialog
                open={cancelOpen}
                onOpenChange={setCancelOpen}
                title={t('finance.cancel_run')}
                description={t('cannot_be_undone')}
                confirmLabel={t('finance.cancel_run')}
                onConfirm={cancel}
            />

            <ConfirmDialog
                open={deleteItem !== null}
                onOpenChange={(open) => !open && setDeleteItem(null)}
                title={t('finance.remove_item')}
                description={deleteItem?.item.description}
                confirmLabel={t('delete')}
                onConfirm={removeItem}
            />

            <ConfirmDialog
                open={removeInvoice !== null}
                onOpenChange={(open) => !open && setRemoveInvoice(null)}
                title={t('delete')}
                description={removeInvoice?.student.name ?? ''}
                confirmLabel={t('delete')}
                onConfirm={removeSelectedInvoice}
            />
        </AppShell>
    );
}
