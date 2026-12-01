<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Equipment held</title>
@php
    $kindName = ['E' => 'Employee', 'D' => 'Department', 'O' => 'Office'][$kind];
    $dept = $kind === 'D' ? $who->name : ($who->department->name ?? '');
    $q = fn ($n) => \App\Support\Inv::qty($n);
    $k = 'background:#f1f3f8;font-weight:bold;padding:4px 6px;border:1px solid #d9dcea;width:16%';
    $v = 'padding:4px 6px;border:1px solid #d9dcea';
@endphp
<style>
    @unless($mpdf) @page { margin: 14mm 12mm 16mm 12mm; } @endunless
    body { font-family: {{ $mpdf ? 'kalpurush' : 'DejaVu Sans, sans-serif' }}; font-size: 9pt; color: #1c2333; }
    .head { width: 100%; border-bottom: 2px solid #4843a5; padding-bottom: 8px; margin-bottom: 10px; }
    .head td { vertical-align: middle; }
    h1 { font-size: 16pt; margin: 0 0 2px; color: #060331; }
    .muted { color: #6a7389; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { background: #4843a5; color: #fff; text-align: left; padding: 5px 6px; font-size: 8.5pt; }
    table.data td { border-bottom: 1px solid #e2e5f0; padding: 4px 6px; vertical-align: top; }
    table.data thead { display: table-header-group; }
    table.data tr { page-break-inside: avoid; }
    .r { text-align: right !important; }
    @unless($mpdf) .foot { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 8pt; color: #6a7389; text-align: center; } @endunless
</style></head><body>
<table class="head"><tr>
    @if(extension_loaded('gd'))<td style="width:56px"><img src="{{ public_path('images/joplc_logo.png') }}" style="height:46px"></td>@endif
    <td><h1>IT Inventory – Equipment Held</h1><div class="muted">Jamuna Oil PLC. &middot; MIS &amp; IT Department</div></td>
    <td style="text-align:right"><div style="font-size:12pt;font-weight:bold;color:#4843a5">{{ $q($rows->sum('held')) }} items</div><div class="muted">as of {{ $generatedAt->format('d M Y') }}</div></td>
</tr></table>
<table style="width:100%;border-collapse:collapse;margin-bottom:10px"><tr>
    <td style="{{ $k }}">Assigned to</td><td style="{{ $v }}">{{ $who->name }}</td>
    <td style="{{ $k }}">Type</td><td style="{{ $v }}">{{ $kindName }}</td>
</tr><tr>
    <td style="{{ $k }}">{{ $kind === 'E' ? 'Employee ID' : 'Equipment lines' }}</td><td style="{{ $v }}">{{ $kind === 'E' ? ($who->employee_id ?: '—') : $rows->count() }}</td>
    <td style="{{ $k }}">Department</td><td style="{{ $v }}">{{ $dept ?: '—' }}</td>
</tr></table>

<table class="data"><thead><tr><th>Equipment</th><th style="width:14%">Asset ID</th><th style="width:14%">Serial number</th><th class="r" style="text-align:right;width:10%">Quantity</th></tr></thead><tbody>
@forelse($rows as $x)
<tr><td>{{ $x->equipment->name }} <span class="muted">({{ $x->equipment->code }})</span></td><td>{{ $x->serial_no ?: '—' }}</td><td>{{ $x->device_sn ?: '—' }}</td><td class="r" style="text-align:right">{{ $q($x->held) }}</td></tr>
@empty
<tr><td colspan="4" class="muted">Nothing is held.</td></tr>
@endforelse
@if($rows->count())<tr><td colspan="3"><strong>Total</strong></td><td class="r" style="text-align:right"><strong>{{ $q($rows->sum('held')) }}</strong></td></tr>@endif
</tbody></table>
<table style="width:100%;margin-top:70px;page-break-inside:avoid"><tr><td style="width:55%"></td>
    <td style="text-align:center;vertical-align:bottom">
        @if($kind === 'E')
        <div style="border-top:1px solid #111;padding-top:4px"><strong>{{ $who->name }}</strong></div>
        <div>{{ $who->designation->name ?? '' }}</div>
        @else
        <div style="border-top:1px solid #111;padding-top:4px;text-align:left">Name:</div>
        <div style="margin-top:22px;border-top:1px solid #111;padding-top:4px;text-align:left">Designation:</div>
        <div style="margin-top:14px"><strong>{{ $who->name }}</strong>@if($kind === 'O' && $dept)<div class="muted">{{ $dept }}</div>@endif</div>
        @endif
    </td></tr></table>
@unless($mpdf)<div class="foot">Generated {{ $generatedAt->format('d M Y h:i A') }} (GMT+6) by {{ $generatedBy }}</div>@endunless
</body></html>
