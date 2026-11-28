<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice / Invois — PPAK UTHM</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #222; margin: 30px; font-size: 12px; }
        h1 { color: #2d6abb; margin: 0 0 6px; font-size: 20px; }
        .muted { color: #666; font-size: 11px; }
        .brand { border-bottom: 3px solid #e3685b; padding-bottom: 10px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; color: #152259; }
        table.meta { border: none; margin-top: 4px; }
        table.meta td { border: none; padding: 3px 10px 3px 0; }
        .right { text-align: right; }
        .total { font-weight: bold; background: #f3f4f6; }
        .discount { color: #b91c1c; }
        .paid { color: #15803d; font-weight: bold; }
        .footer { margin-top: 22px; font-size: 10px; color: #888; border-top: 1px solid #ddd; padding-top: 8px; }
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
                    <img src="{{ $ppakLogo }}" style="height:46px;vertical-align:middle;" alt="PPAK">
                    <span style="font-size:18px;font-weight:bold;color:#152259;margin-left:10px;vertical-align:middle;">PPAK UTHM CONNECT</span>
                </td>
                <td style="border:none;padding:0;text-align:right;vertical-align:middle;">
                    <img src="{{ $uthmLogo }}" style="height:34px;" alt="UTHM">
                </td>
            </tr>
        </table>
        <p class="muted" style="margin:6px 0 0;">Pusat Pendidikan Awal Kanak-Kanak, Universiti Tun Hussein Onn Malaysia</p>
    </div>

    <h1>Invoice / Invois</h1>

    <table class="meta">
        <tr>
            <td><strong>Invoice No.</strong><br>{{ $record->invoice_no ?? $record->id }}</td>
            <td><strong>Period / Tempoh</strong><br>{{ $record->month }} {{ $record->billing_year }}</td>
            <td><strong>Due / Akhir</strong><br>{{ $record->due_on?->format('d/m/Y') ?? '—' }}</td>
            <td><strong>Status</strong><br>{{ __(config('finance.invoice_statuses.'.$record->status, $record->status)) }}</td>
        </tr>
        <tr>
            <td><strong>Parent / Ibu bapa</strong><br>{{ $record->student?->parent?->name ?? '—' }}</td>
            <td><strong>Student / Murid</strong><br>{{ $record->student?->name ?? '—' }}</td>
            <td><strong>Class / Kelas</strong><br>{{ $record->student ? \App\Models\Student::classLabelStatic($record->student->class) : '—' }}</td>
            <td><strong>Centre / Pusat</strong><br>{{ $record->student?->centre?->name ?? '—' }}</td>
        </tr>
    </table>

    @if ($record->items->isEmpty())
        <table>
            <thead><tr><th>Description / Keterangan</th><th class="right">Amount / Jumlah</th></tr></thead>
            <tbody>
                <tr>
                    <td>{{ $record->notes ?: 'Fee / Yuran' }}</td>
                    <td class="right">RM {{ number_format((float) $record->amount, 2) }}</td>
                </tr>
            </tbody>
        </table>
    @else
        <table>
            <thead>
                <tr>
                    <th>Description / Keterangan</th>
                    <th>Category / Kategori</th>
                    <th class="right">Qty</th>
                    <th class="right">Unit / Seunit</th>
                    <th class="right">Total / Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($record->items as $item)
                    <tr>
                        <td>
                            {{ $item->description }}
                            @if ($item->reason)
                                <span class="muted"> — {{ $item->reason }}</span>
                            @endif
                        </td>
                        <td>{{ $item->category ?? '—' }}</td>
                        <td class="right">{{ number_format((float) $item->quantity, 2) }}</td>
                        <td class="right">RM {{ number_format((float) $item->unit_amount, 2) }}</td>
                        <td class="right {{ $item->kind === 'discount' ? 'discount' : '' }}">
                            {{ $item->kind === 'discount' ? '-' : '' }}RM {{ number_format((float) $item->total, 2) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="4" class="right">Subtotal</td><td class="right">RM {{ number_format((float) $record->subtotal, 2) }}</td></tr>
                @if ((float) $record->discount_total > 0)
                    <tr><td colspan="4" class="right">Discount / Diskaun</td><td class="right discount">-RM {{ number_format((float) $record->discount_total, 2) }}</td></tr>
                @endif
                <tr class="total"><td colspan="4" class="right">Total</td><td class="right">RM {{ number_format((float) $record->amount, 2) }}</td></tr>
                <tr><td colspan="4" class="right">Paid / Dibayar</td><td class="right paid">RM {{ number_format((float) $record->amount_paid, 2) }}</td></tr>
                <tr><td colspan="4" class="right">Balance / Baki</td><td class="right">RM {{ number_format((float) $record->balance, 2) }}</td></tr>
            </tfoot>
        </table>
    @endif

    @if ($record->allocations && $record->allocations->isNotEmpty())
        <p style="margin-top:16px;font-weight:bold;">Payments / Pembayaran</p>
        <table>
            <thead>
                <tr><th>Receipt No.</th><th>Date / Tarikh</th><th>Method / Kaedah</th><th>Reference</th><th class="right">Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($record->allocations as $allocation)
                    <tr>
                        <td>{{ $allocation->payment?->payment_no ?? '—' }}</td>
                        <td>{{ $allocation->payment?->paid_at?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $allocation->payment?->method ?? '—' }}</td>
                        <td>{{ $allocation->payment?->reference ?? '—' }}</td>
                        <td class="right">RM {{ number_format((float) $allocation->amount - (float) $allocation->refunded_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        This document was generated automatically by the PPAK UTHM Connect system.
        Dokumen ini dijana secara automatik oleh sistem PPAK UTHM Connect.
    </div>
</body>
</html>
