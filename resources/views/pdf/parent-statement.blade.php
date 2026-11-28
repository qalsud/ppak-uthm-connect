<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement / Penyata — PPAK UTHM</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #222; margin: 28px; font-size: 11px; }
        h1 { color: #2d6abb; margin: 0 0 6px; font-size: 20px; }
        .muted { color: #666; font-size: 10px; }
        .brand { border-bottom: 3px solid #e3685b; padding-bottom: 10px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 5px 7px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; color: #152259; }
        .right { text-align: right; }
        .total { font-weight: bold; background: #f3f4f6; }
        .footer { margin-top: 20px; font-size: 9px; color: #888; border-top: 1px solid #ddd; padding-top: 8px; }
        h2 { font-size: 14px; color: #152259; margin: 18px 0 4px; }
    </style>
</head>
<body>
    <div class="brand">
        @php
            $ppakLogo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo-ppak.png')));
            $uthmLogo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo-uthm.png')));
        @endphp
        <table style="border:none;">
            <tr>
                <td style="border:none;padding:0;vertical-align:middle;">
                    <img src="{{ $ppakLogo }}" style="height:44px;vertical-align:middle;" alt="PPAK">
                    <span style="font-size:17px;font-weight:bold;color:#152259;margin-left:10px;vertical-align:middle;">PPAK UTHM CONNECT</span>
                </td>
                <td style="border:none;padding:0;text-align:right;vertical-align:middle;">
                    <img src="{{ $uthmLogo }}" style="height:32px;" alt="UTHM">
                </td>
            </tr>
        </table>
        <p class="muted" style="margin:6px 0 0;">Pusat Pendidikan Awal Kanak-Kanak, Universiti Tun Hussein Onn Malaysia</p>
    </div>

    <h1>Statement / Penyata {{ $year }}</h1>
    <p class="muted">
        Parent / Ibu bapa: <strong>{{ $parent->name }}</strong> · Generated / Dijana: {{ $issuedAt->format('d/m/Y H:i') }}
    </p>

    <table style="width:auto;border:none;margin-top:6px;">
        <tr>
            <td style="border:none;padding:2px 14px 2px 0;">Billed / Dibilkan: <strong>RM {{ number_format((float) $totals['billed'], 2) }}</strong></td>
            <td style="border:none;padding:2px 14px 2px 0;">Paid / Dibayar: <strong>RM {{ number_format((float) $totals['paid'], 2) }}</strong></td>
            <td style="border:none;padding:2px 14px 2px 0;">Outstanding / Tertunggak: <strong>RM {{ number_format((float) $totals['outstanding'], 2) }}</strong></td>
            <td style="border:none;padding:2px 14px 2px 0;">Refunded / Dikembalikan: <strong>RM {{ number_format((float) $totals['refunded'], 2) }}</strong></td>
        </tr>
    </table>

    @foreach ($children as $child)
        @php $childInvoices = $child->financialRecords; @endphp
        @if ($childInvoices->isNotEmpty())
            <h2>{{ $child->name }} — {{ $child->classLabel }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Period</th>
                        <th>Due</th>
                        <th>Status</th>
                        <th class="right">Total</th>
                        <th class="right">Paid</th>
                        <th class="right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($childInvoices as $invoice)
                        <tr>
                            <td>{{ $invoice->invoice_no ?? $invoice->id }}</td>
                            <td>{{ $invoice->month }} {{ $invoice->billing_year }}</td>
                            <td>{{ $invoice->due_on?->format('d/m/Y') ?? '—' }}</td>
                            <td>{{ __(config('finance.invoice_statuses.'.$invoice->status, $invoice->status)) }}</td>
                            <td class="right">RM {{ number_format((float) $invoice->amount, 2) }}</td>
                            <td class="right">RM {{ number_format((float) $invoice->amount_paid, 2) }}</td>
                            <td class="right">RM {{ number_format((float) $invoice->balance, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    <h2>Payments / Pembayaran</h2>
    @if ($payments->isEmpty())
        <p class="muted">No payments recorded for this year. / Tiada pembayaran direkodkan untuk tahun ini.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Receipt No.</th>
                    <th>Date</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th>Allocated To</th>
                    <th class="right">Amount</th>
                    <th class="right">Refunded</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payments as $payment)
                    <tr>
                        <td>{{ $payment->payment_no ?? $payment->id }}</td>
                        <td>{{ $payment->paid_at?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ __(config('finance.payment_methods.'.$payment->method, $payment->method)) }}</td>
                        <td>{{ $payment->reference ?? '—' }}</td>
                        <td>
                            @foreach ($payment->allocations as $allocation)
                                {{ $allocation->invoice?->invoice_no }}@if (!$loop->last), @endif
                            @endforeach
                        </td>
                        <td class="right">RM {{ number_format((float) $payment->amount, 2) }}</td>
                        <td class="right">RM {{ number_format((float) ($payment->refunded_amount ?? 0), 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        This statement was generated automatically by the PPAK UTHM Connect system.
        Penyata ini dijana secara automatik oleh sistem PPAK UTHM Connect.
    </div>
</body>
</html>
