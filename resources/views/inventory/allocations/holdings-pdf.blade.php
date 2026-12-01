<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Who has what</title>
@php $q = fn ($n) => \App\Support\Inv::qty($n); $kinds = ['EMPLOYEE' => 'Employee', 'DEPARTMENT' => 'Department', 'OFFICE' => 'Office']; @endphp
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
    .who td { background: #eef0ff; border-top: 2px solid #4843a5; font-weight: bold; }
    @unless($mpdf) .foot { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 8pt; color: #6a7389; text-align: center; } @endunless
</style></head><body>
<table class="head"><tr>
    @if(extension_loaded('gd'))<td style="width:56px"><img src="{{ public_path('images/joplc_logo.png') }}" style="height:46px"></td>@endif
    <td><h1>IT Inventory – Who Has What</h1><div class="muted">Jamuna Oil PLC. &middot; MIS &amp; IT Department</div>@if(count($filters))<div class="muted">{{ implode(' · ', $filters) }}</div>@endif</td>
    <td style="text-align:right"><div style="font-size:12pt;font-weight:bold;color:#4843a5">{{ $groups->count() }} holders</div><div class="muted">{{ $q($rows->sum('held')) }} items &middot; as of {{ $generatedAt->format('d M Y') }}</div></td>
</tr></table>

<table class="data"><thead><tr><th>Equipment</th><th style="width:14%">Asset ID</th><th style="width:14%">Serial number</th><th style="width:13%">Since</th><th class="r" style="text-align:right;width:10%">Quantity</th></tr></thead><tbody>
@forelse($groups as $g)
@php $h = $g->first(); @endphp
<tr class="who"><td colspan="4">{{ $h->holder }} <span class="muted" style="font-weight:normal">· {{ $kinds[$h->holder_type] ?? '' }}@if($h->dept) · {{ $h->dept }}@endif</span></td><td class="r" style="text-align:right">{{ $q($g->sum('held')) }}</td></tr>
@foreach($g as $x)
<tr><td>{{ $x->equipment->name }} <span class="muted">({{ $x->equipment->code }})</span></td><td>{{ $x->serial_no ?: '—' }}</td><td>{{ $x->device_sn ?: '—' }}</td><td>{{ $x->since ? \Carbon\Carbon::parse($x->since)->format('d M Y') : '—' }}</td><td class="r">{{ $q($x->held) }}</td></tr>
@endforeach
@empty
<tr><td colspan="5" class="muted">Nothing is allocated.</td></tr>
@endforelse
@if($rows->count())<tr><td colspan="4"><strong>Total</strong></td><td class="r"><strong>{{ $q($rows->sum('held')) }}</strong></td></tr>@endif
</tbody></table>
@unless($mpdf)<div class="foot">Generated {{ $generatedAt->format('d M Y h:i A') }} (GMT+6) by {{ $generatedBy }}</div>@endunless
</body></html>
