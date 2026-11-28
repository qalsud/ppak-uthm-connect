import { router, useForm } from '@inertiajs/react';
import { Layers, Pencil, Plus, Trash2, UserCog } from 'lucide-react';
import { useState } from 'react';

import ConfirmDialog from '@/Components/confirm-dialog';
import EmptyState from '@/Components/empty-state';
import FormDialog from '@/Components/form-dialog';
import IconButton from '@/Components/icon-button';
import PageHeader from '@/Components/page-header';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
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
import { useI18n } from '@/lib/i18n';
import { adminBottomNav, adminNav } from '@/lib/navigation';
import AppShell from '@/Layouts/app-shell';

type FeeItem = {
    id: number;
    name: string;
    code: string | null;
    category: string;
    default_amount: string;
    is_recurring: boolean;
    is_active: boolean;
    sort_order: number;
    description: string | null;
    rates: Array<{
        id: number;
        centre_id: number | null;
        class: string | null;
        amount: string;
        is_active: boolean;
        centre: { id: number; name: string; short_name: string | null } | null;
    }>;
};

type Override = {
    id: number;
    student_id: number;
    fee_item_id: number;
    amount: string | null;
    discount_percent: string | null;
    reason: string | null;
    effective_from: string | null;
    effective_to: string | null;
    is_active: boolean;
    student: { id: number; name: string; class: string } | null;
    fee_item: { id: number; name: string } | null;
};

type Centre = { id: number; name: string; short_name: string | null };
type Student = { id: number; name: string; class: string; centre_id: number | null };

export default function FeeItems({
    items,
    overrides,
    centres,
    classes,
    students,
    categories,
}: {
    items: FeeItem[];
    overrides: Override[];
    centres: Centre[];
    classes: string[];
    students: Student[];
    categories: Record<string, string>;
}) {
    const { t } = useI18n();
    const [itemOpen, setItemOpen] = useState(false);
    const [editing, setEditing] = useState<FeeItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<FeeItem | null>(null);

    const [rateOpen, setRateOpen] = useState(false);
    const [rateItem, setRateItem] = useState<FeeItem | null>(null);

    const [overrideOpen, setOverrideOpen] = useState(false);
    const [overrideTarget, setOverrideTarget] = useState<Override | null>(null);
    const [deleteOverride, setDeleteOverride] = useState<Override | null>(null);

    const itemForm = useForm({
        name: '',
        code: '',
        category: 'tuition',
        default_amount: '0.00',
        is_recurring: true,
        is_active: true,
        sort_order: '0',
        description: '',
    });

    const rateForm = useForm({
        fee_item_id: '',
        centre_id: '',
        class: '',
        amount: '0.00',
    });

    const overrideForm = useForm({
        student_id: '',
        fee_item_id: '',
        amount: '',
        discount_percent: '',
        reason: '',
        effective_from: '',
        effective_to: '',
    });

    const openCreate = () => {
        setEditing(null);
        itemForm.setData({
            name: '',
            code: '',
            category: 'tuition',
            default_amount: '0.00',
            is_recurring: true,
            is_active: true,
            sort_order: String(items.length),
            description: '',
        });
        itemForm.clearErrors();
        setItemOpen(true);
    };

    const openEdit = (item: FeeItem) => {
        setEditing(item);
        itemForm.setData({
            name: item.name,
            code: item.code ?? '',
            category: item.category,
            default_amount: String(item.default_amount),
            is_recurring: item.is_recurring,
            is_active: item.is_active,
            sort_order: String(item.sort_order),
            description: item.description ?? '',
        });
        itemForm.clearErrors();
        setItemOpen(true);
    };

    const submitItem = () => {
        const options = { preserveScroll: true, onSuccess: () => setItemOpen(false) };

        if (editing) {
            itemForm.put(route('admin.fee-items.update', editing.id), options);
        } else {
            itemForm.post(route('admin.fee-items.store'), options);
        }
    };

    const openRate = (item: FeeItem) => {
        setRateItem(item);
        rateForm.setData({ fee_item_id: String(item.id), centre_id: '', class: '', amount: String(item.default_amount) });
        rateForm.clearErrors();
        setRateOpen(true);
    };

    const submitRate = () =>
        rateForm.post(route('admin.fee-items.rates.store'), {
            preserveScroll: true,
            onSuccess: () => setRateOpen(false),
        });

    const openOverride = (target?: Override) => {
        setOverrideTarget(target ?? null);
        overrideForm.setData({
            student_id: target ? String(target.student_id) : '',
            fee_item_id: target ? String(target.fee_item_id) : '',
            amount: target?.amount ? String(target.amount) : '',
            discount_percent: target?.discount_percent ? String(target.discount_percent) : '',
            reason: target?.reason ?? '',
            effective_from: target?.effective_from ?? '',
            effective_to: target?.effective_to ?? '',
        });
        overrideForm.clearErrors();
        setOverrideOpen(true);
    };

    const submitOverride = () => {
        const options = { preserveScroll: true, onSuccess: () => setOverrideOpen(false) };

        if (overrideTarget) {
            overrideForm.put(route('admin.fee-items.overrides.update', overrideTarget.id), options);
        } else {
            overrideForm.post(route('admin.fee-items.overrides.store'), options);
        }
    };

    const deactivateItem = () => {
        if (!deleteTarget) {
            return;
        }

        router.delete(route('admin.fee-items.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => setDeleteTarget(null),
        });
    };

    const deactivateOverride = () => {
        if (!deleteOverride) {
            return;
        }

        router.delete(route('admin.fee-items.overrides.destroy', deleteOverride.id), {
            preserveScroll: true,
            onFinish: () => setDeleteOverride(null),
        });
    };

    const centreLabel = (id: number | null) => {
        if (!id) {
            return t('all_centres');
        }

        const centre = centres.find((entry) => entry.id === id);

        return centre?.short_name ?? centre?.name ?? '—';
    };

    const classLabel = (value: string | null) => (value ? value : t('all_classes'));

    return (
        <AppShell nav={adminNav} bottomNav={adminBottomNav} title={t('admin')}>
            <PageHeader title={t('finance.fee_items')} description={t('finance.fee_items_desc')}>
                <Button onClick={openCreate} className="gap-1.5">
                    <Plus className="size-4" />
                    {t('finance.fee_item')}
                </Button>
                <Button variant="outline" onClick={() => openOverride()} className="gap-1.5">
                    <UserCog className="size-4" />
                    {t('finance.student_overrides')}
                </Button>
            </PageHeader>

            {items.length === 0 ? (
                <Card className="rounded-2xl border-0 shadow-sm">
                    <EmptyState icon={Layers} title={t('finance.no_fee_items')} description={t('finance.fee_items_desc')} />
                </Card>
            ) : (
                <div className="grid gap-4 lg:grid-cols-2">
                    {items.map((item) => (
                        <Card key={item.id} className="rounded-2xl border-0 shadow-sm">
                            <CardHeader className="flex-row items-start justify-between gap-3 pb-2">
                                <div>
                                    <CardTitle className="text-base">{item.name}</CardTitle>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {categories[item.category] ?? item.category}
                                        {' · '}
                                        {item.is_recurring ? t('finance.recurring') : t('finance.one_off')}
                                    </p>
                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                        <Badge variant="secondary">
                                            RM {Number(item.default_amount).toFixed(2)}
                                        </Badge>
                                        {!item.is_active && <Badge variant="outline">{t('inactive')}</Badge>}
                                    </div>
                                </div>
                                <div className="flex shrink-0">
                                    <IconButton label={t('edit')} onClick={() => openEdit(item)}>
                                        <Pencil className="size-4" />
                                    </IconButton>
                                    <IconButton destructive label={t('deactivate')} onClick={() => setDeleteTarget(item)}>
                                        <Trash2 className="size-4" />
                                    </IconButton>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {item.description && (
                                    <p className="text-xs text-muted-foreground">{item.description}</p>
                                )}

                                <div>
                                    <div className="mb-1.5 flex items-center justify-between">
                                        <p className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                            {t('finance.rate_overrides')}
                                        </p>
                                        <Button size="sm" variant="outline" onClick={() => openRate(item)}>
                                            <Plus className="size-3.5" />
                                            {t('add')}
                                        </Button>
                                    </div>
                                    {item.rates.length === 0 ? (
                                        <p className="text-xs text-muted-foreground">{t('no_data')}</p>
                                    ) : (
                                        <div className="space-y-1">
                                            {item.rates.filter((rate) => rate.is_active).map((rate) => (
                                                <div
                                                    key={rate.id}
                                                    className="flex items-center justify-between rounded-lg bg-muted/50 px-2.5 py-1.5 text-xs"
                                                >
                                                    <span>
                                                        {centreLabel(rate.centre_id)} · {classLabel(rate.class)}
                                                    </span>
                                                    <span className="font-medium">RM {Number(rate.amount).toFixed(2)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}

            <Card className="mt-6 rounded-2xl border-0 shadow-sm">
                <CardHeader className="flex-row items-center justify-between gap-3 pb-2">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <UserCog className="size-4 text-primary" />
                        {t('finance.student_overrides')}
                    </CardTitle>
                    <Button size="sm" variant="outline" onClick={() => openOverride()} className="gap-1.5">
                        <Plus className="size-3.5" />
                        {t('add')}
                    </Button>
                </CardHeader>
                <CardContent>
                    {overrides.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">{t('no_data')}</p>
                    ) : (
                        <div className="divide-y rounded-xl border">
                            {overrides.map((override) => (
                                <div key={override.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">{override.student?.name ?? '—'}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {override.fee_item?.name ?? '—'}
                                            {' · '}
                                            {override.amount !== null
                                                ? `RM ${Number(override.amount).toFixed(2)}`
                                                : `${Number(override.discount_percent).toFixed(1)}% ${t('finance.discount')}`}
                                            {override.reason ? ` · ${override.reason}` : ''}
                                        </p>
                                        {(override.effective_from || override.effective_to) && (
                                            <p className="text-[11px] text-muted-foreground">
                                                {override.effective_from ?? '—'} → {override.effective_to ?? '—'}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-1">
                                        {!override.is_active && <Badge variant="outline">{t('inactive')}</Badge>}
                                        <IconButton label={t('edit')} onClick={() => openOverride(override)}>
                                            <Pencil className="size-4" />
                                        </IconButton>
                                        <IconButton destructive label={t('deactivate')} onClick={() => setDeleteOverride(override)}>
                                            <Trash2 className="size-4" />
                                        </IconButton>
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
                title={editing ? `${t('edit')} ${t('finance.fee_item')}` : `${t('add')} ${t('finance.fee_item')}`}
                onSubmit={submitItem}
                submitLabel={t('save')}
                processing={itemForm.processing}
            >
                <FormGrid>
                    <FormField label={t('name')} error={itemForm.errors.name}>
                        <Input value={itemForm.data.name} onChange={(e) => itemForm.setData('name', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.category')} error={itemForm.errors.category}>
                        <Select value={itemForm.data.category} onValueChange={(value) => itemForm.setData('category', value)}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                {Object.entries(categories).map(([value, label]) => (
                                    <SelectItem key={value} value={value}>{label}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField label={`${t('finance.default_amount')} (RM)`} error={itemForm.errors.default_amount}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={itemForm.data.default_amount}
                            onChange={(e) => itemForm.setData('default_amount', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.code')} error={itemForm.errors.code}>
                        <Input value={itemForm.data.code} onChange={(e) => itemForm.setData('code', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.sort_order')} error={itemForm.errors.sort_order}>
                        <Input
                            type="number"
                            min="0"
                            value={itemForm.data.sort_order}
                            onChange={(e) => itemForm.setData('sort_order', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('description')} error={itemForm.errors.description} className="sm:col-span-2">
                        <Textarea
                            rows={2}
                            value={itemForm.data.description}
                            onChange={(e) => itemForm.setData('description', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
                <FormCheckbox
                    label={t('finance.recurring')}
                    checked={itemForm.data.is_recurring}
                    onChange={(checked) => itemForm.setData('is_recurring', checked)}
                />
                <FormCheckbox
                    label={t('active')}
                    checked={itemForm.data.is_active}
                    onChange={(checked) => itemForm.setData('is_active', checked)}
                />
            </FormDialog>

            <FormDialog
                open={rateOpen}
                onOpenChange={setRateOpen}
                title={`${t('finance.rate_overrides')} · ${rateItem?.name ?? ''}`}
                onSubmit={submitRate}
                submitLabel={t('save')}
                processing={rateForm.processing}
                maxWidth="max-w-lg"
            >
                <FormField label={t('centre')}>
                    <Select
                        value={rateForm.data.centre_id || '__all'}
                        onValueChange={(value) => rateForm.setData('centre_id', value === '__all' ? '' : value)}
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
                <FormField label={t('class')}>
                    <Select
                        value={rateForm.data.class || '__all'}
                        onValueChange={(value) => rateForm.setData('class', value === '__all' ? '' : value)}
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
                <FormField label={`${t('amount')} (RM)`} error={rateForm.errors.amount}>
                    <Input
                        type="number"
                        step="0.01"
                        min="0"
                        value={rateForm.data.amount}
                        onChange={(e) => rateForm.setData('amount', e.target.value)}
                    />
                </FormField>
            </FormDialog>

            <FormDialog
                open={overrideOpen}
                onOpenChange={setOverrideOpen}
                title={overrideTarget ? `${t('edit')} ${t('finance.student_overrides')}` : t('finance.student_overrides')}
                onSubmit={submitOverride}
                submitLabel={t('save')}
                processing={overrideForm.processing}
            >
                <FormField label={t('student')} error={overrideForm.errors.student_id}>
                    <Select
                        value={overrideForm.data.student_id}
                        onValueChange={(value) => overrideForm.setData('student_id', value)}
                    >
                        <SelectTrigger><SelectValue placeholder={t('select_student')} /></SelectTrigger>
                        <SelectContent>
                            {students.map((student) => (
                                <SelectItem key={student.id} value={String(student.id)}>
                                    {student.name} · {student.class}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField label={t('finance.fee_item')} error={overrideForm.errors.fee_item_id}>
                    <Select
                        value={overrideForm.data.fee_item_id}
                        onValueChange={(value) => overrideForm.setData('fee_item_id', value)}
                    >
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {items.map((item) => (
                                <SelectItem key={item.id} value={String(item.id)}>{item.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormGrid>
                    <FormField label={`${t('finance.override_amount')} (RM)`} error={overrideForm.errors.amount}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={overrideForm.data.amount}
                            onChange={(e) => overrideForm.setData('amount', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.discount_percent')} error={overrideForm.errors.discount_percent}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            value={overrideForm.data.discount_percent}
                            onChange={(e) => overrideForm.setData('discount_percent', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.reason')} error={overrideForm.errors.reason} className="sm:col-span-2">
                        <Input value={overrideForm.data.reason} onChange={(e) => overrideForm.setData('reason', e.target.value)} />
                    </FormField>
                    <FormField label={t('finance.effective_from')} error={overrideForm.errors.effective_from}>
                        <Input
                            type="date"
                            value={overrideForm.data.effective_from}
                            onChange={(e) => overrideForm.setData('effective_from', e.target.value)}
                        />
                    </FormField>
                    <FormField label={t('finance.effective_to')} error={overrideForm.errors.effective_to}>
                        <Input
                            type="date"
                            value={overrideForm.data.effective_to}
                            onChange={(e) => overrideForm.setData('effective_to', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
            </FormDialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title={`${t('deactivate')}: ${deleteTarget?.name ?? ''}?`}
                description={t('cannot_be_undone')}
                confirmLabel={t('deactivate')}
                onConfirm={deactivateItem}
            />

            <ConfirmDialog
                open={deleteOverride !== null}
                onOpenChange={(open) => !open && setDeleteOverride(null)}
                title={`${t('deactivate')}: ${deleteOverride?.student?.name ?? ''}?`}
                description={t('cannot_be_undone')}
                confirmLabel={t('deactivate')}
                onConfirm={deactivateOverride}
            />
        </AppShell>
    );
}
