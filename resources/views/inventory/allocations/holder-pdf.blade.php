<!DOCTYPE html>
<html lang="bn"><head><meta charset="utf-8"><title>ধারণকৃত সামগ্রী</title>
@php
    // Bangla digits for dates and quantities; names, asset IDs and serial numbers stay as they are
    $bn = fn ($v) => strtr((string) $v, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    $months = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    $dt = fn ($d) => $bn($d->format('d')).' '.$months[(int) $d->format('n') - 1].' '.$bn($d->format('Y'));
    $q = fn ($n) => $bn(\App\Support\Inv::qty($n));
    $dept = $kind === 'D' ? $who->name : ($who->department->name ?? '');
    $k = 'background:#f1f3f8;font-weight:bold;padding:4px 6px;border:1px solid #b8bfcd;width:18%';
    $v = 'padding:4px 6px;border:1px solid #b8bfcd';
@endphp
<style>
    body { font-family: kalpurush; font-size: 11pt; color: #1c2333; }
    h1 { font-size: 16pt; margin: 4px 0 8px; color: #060331; text-align: center; }
    table { width: 100%; border-collapse: collapse; }
    .items th { background: #060331; color: #ffffff; padding: 5px 6px; text-align: left; font-size: 10.5pt; }
    .items td { padding: 4px 6px; border: 1px solid #b8bfcd; vertical-align: top; }
    .items tr { page-break-inside: avoid; }
</style>
</head><body>
<table style="margin-bottom:8px;border-bottom:2px solid #4843a5"><tr>
    <td style="width:60px"><img src="{{ public_path('images/joplc_logo.png') }}" style="height:56px"></td>
    <td style="vertical-align:middle;text-align:center">
        <div style="font-size:15pt;font-weight:bold;color:#060331">যমুনা অয়েল পিএলসি.</div>
        <div style="font-size:9.5pt;color:#434b60">(বাংলাদেশ পেট্রোলিয়াম কর্পোরেশনের একটি অঙ্গ প্রতিষ্ঠান)</div>
        <div style="font-size:9.5pt;color:#434b60">আগ্রাবাদ বাণিজ্যিক এলাকা, চট্টগ্রাম</div>
        <div style="font-size:10.5pt;font-weight:bold">এমআইএস ও আইটি বিভাগ</div>
    </td>
    <td style="width:60px"></td>
</tr></table>
<h1>বর্তমানে ধারণকৃত কম্পিউটার ও কম্পিউটার সামগ্রী</h1>
<table style="margin-bottom:10px"><tr>
    <td style="{{ $k }}">ব্যবহারকারী</td><td style="{{ $v }}">{{ $who->name }}</td>
    <td style="{{ $k }}">বিভাগ</td><td style="{{ $v }}">{{ $dept ?: '—' }}</td>
</tr><tr>
    <td style="{{ $k }}">{{ $kind === 'E' ? 'আইডি' : 'আইটেম সংখ্যা' }}</td><td style="{{ $v }}">{{ $kind === 'E' ? ($who->employee_id ?: '—') : $bn($rows->count()) }}</td>
    <td style="{{ $k }}">মোট পরিমাণ</td><td style="{{ $v }}">{{ $q($rows->sum('held')) }}</td>
</tr><tr>
    <td style="{{ $k }}">তারিখ</td><td style="{{ $v }}" colspan="3">{{ $dt($generatedAt) }}</td>
</tr></table>

<table class="items"><thead><tr><th style="width:7%">ক্রম</th><th>ডিভাইস এর নাম</th><th style="width:17%">আইটেম আইডি</th><th style="width:20%">সিরিয়াল নম্বর</th><th style="width:12%;text-align:right">পরিমাণ</th></tr></thead><tbody>
@forelse($rows as $i => $x)
<tr><td>{{ $bn($i + 1) }}</td><td>{{ $x->equipment->name }} <span style="color:#6a7389">({{ $x->equipment->code }})</span></td><td>{{ $x->serial_no ?: '—' }}</td><td>{{ $x->device_sn ?: '—' }}</td><td style="text-align:right">{{ $q($x->held) }}</td></tr>
@empty
<tr><td colspan="5" style="color:#6a7389">কোনো সামগ্রী নেই।</td></tr>
@endforelse
@if($rows->count())<tr><td colspan="4"><strong>মোট</strong></td><td style="text-align:right"><strong>{{ $q($rows->sum('held')) }}</strong></td></tr>@endif
</tbody></table>

<table style="width:100%;margin-top:50px;page-break-inside:avoid"><tr><td style="width:50%"></td>
    <td>
        <div style="font-weight:bold;border-bottom:1px solid #111;padding-bottom:3px;margin-bottom:6px">যাচাইকারী</div>
        <table style="width:100%">
            <tr><td style="width:24%;padding:12px 0 4px">স্বাক্ষর:</td><td style="border-bottom:1px solid #111">&nbsp;</td></tr>
            <tr><td style="padding:12px 0 4px">তারিখ:</td><td style="border-bottom:1px solid #111">&nbsp;</td></tr>
            <tr><td style="padding:12px 0 4px">নাম:</td><td style="border-bottom:1px solid #111">@if($kind === 'E'){{ $who->name }}@else&nbsp;@endif</td></tr>
            <tr><td style="padding:12px 0 4px">পদবি:</td><td style="border-bottom:1px solid #111">@if($kind === 'E'){{ $who->designation->name ?? '' }}@else&nbsp;@endif</td></tr>
        </table>
    </td></tr></table>
</body></html>
