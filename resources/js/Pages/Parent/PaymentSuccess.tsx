import { CheckCircle2, Download } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { formatDate } from '@/lib/date';
import { useI18n } from '@/lib/i18n';
import { parentBottomNav, parentNav } from '@/lib/navigation';
import AppShell from '@/Layouts/app-shell';

type Payment = {
    id: number;
    payment_no: string | null;
    amount: number;
    net_amount: number;
    status: string;
    method: string;
    paid_at: string | null;
    student: { id: number; name: string } | null;
};

type Record = {
    id: number;
    invoice_no: string | null;
    month: string;
    year: number;
    amount: number;
    paid_on: string | null;
    student: string | null;
};

export default function PaymentSuccess({
    payment,
    records,
}: {
    payment: Payment;
    records: Record[];
}) {
    const { t } = useI18n();
    const paid = ['paid', 'partially_refunded', 'refunded'].includes(payment.status);

    return (
        <AppShell nav={parentNav} bottomNav={parentBottomNav} title={t('parent')}>
            <div className="mx-auto max-w-2xl space-y-6">
                <Card>
                    <CardHeader className="items-center text-center">
                        <CheckCircle2
                            className={`mb-2 size-12 ${paid ? 'text-emerald-500' : 'text-amber-500'}`}
                        />
                        <CardTitle className="text-xl">
                            <h1>{paid ? t('payment_successful') : t('payment_under_review')}</h1>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('finance.payment_no')}</span>
                            <span className="font-medium">{payment.payment_no}</span>
                        </div>
                        {payment.student && (
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">{t('student')}</span>
                                <span className="font-medium">{payment.student.name}</span>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('amount')}</span>
                            <span className="font-bold">RM {Number(payment.amount).toFixed(2)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('finance.payment_method')}</span>
                            <span>{t(`finance.methods.${payment.method}`)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('status')}</span>
                            <Badge variant={paid ? 'default' : 'secondary'} className={paid ? 'bg-emerald-600' : ''}>
                                {t(`finance.${payment.status}`)}
                            </Badge>
                        </div>
                        {payment.paid_at && (
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">{t('payments.paid_on')}</span>
                                <span>{formatDate(payment.paid_at)}</span>
                            </div>
                        )}

                        {paid && (
                            <Button asChild className="w-full gap-2">
                                <a href={route('parent.payments.receipt', { payment: payment.id })} target="_blank">
                                    <Download className="size-4" />
                                    {t('payments.download')}
                                </a>
                            </Button>
                        )}
                        {!paid && (
                            <p className="rounded bg-amber-50 p-3 text-xs text-amber-700">
                                {t('payments.not_paid')}
                            </p>
                        )}
                    </CardContent>
                </Card>

                {records.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('finance.invoices')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('finance.invoice_no')}</TableHead>
                                        <TableHead>{t('finance.period')}</TableHead>
                                        <TableHead>{t('student')}</TableHead>
                                        <TableHead>{t('amount')}</TableHead>
                                        <TableHead>{t('payments.paid_on')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {records.map((record) => (
                                        <TableRow key={record.id}>
                                            <TableCell className="font-mono text-xs">{record.invoice_no}</TableCell>
                                            <TableCell>{record.month} {record.year}</TableCell>
                                            <TableCell>{record.student}</TableCell>
                                            <TableCell>RM {Number(record.amount).toFixed(2)}</TableCell>
                                            <TableCell>{record.paid_on ? formatDate(record.paid_on) : '—'}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppShell>
    );
}
