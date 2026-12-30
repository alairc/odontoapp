{{-- A report of the clinic in A4, in portrait or landscape (RN-REL-010). The header of the table repeats on every page. Nothing loads from outside (ADR-0008 §3). --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $sheet->title }}</title>
<style>
@page { @bottom-left { content: "Documento gerado pelo OdontoApp"; font: 10px 'IBM Plex Sans', 'Noto Sans', 'DejaVu Sans', Arial, sans-serif; color: #4A5B68; } @bottom-right { content: "Página " counter(page) " de " counter(pages); font: 10px 'IBM Plex Sans', 'Noto Sans', 'DejaVu Sans', Arial, sans-serif; color: #4A5B68; } }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #FFFFFF; }
body { font-family: 'IBM Plex Sans', 'Noto Sans', 'DejaVu Sans', 'Liberation Sans', Arial, sans-serif; color: #12202B; font-size: 12px; line-height: 1.4; }
.letterhead { display: flex; gap: 14px; align-items: center; padding-bottom: 12px; border-bottom: 1px solid #12202B; }
.logo { width: 56px; height: 56px; object-fit: contain; flex-shrink: 0; }
.clinic { display: flex; flex-direction: column; gap: 2px; }
.clinic-name { font-size: 16px; font-weight: 700; }
.muted { color: #4A5B68; font-size: 11px; }
.heading { margin-left: auto; text-align: right; display: flex; flex-direction: column; gap: 2px; }
.kind { font-size: 10px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #4A5B68; }
h1 { margin: 0; font-size: 19px; line-height: 1.2; font-weight: 700; }
h2 { margin: 0 0 4px; font-size: 13px; font-weight: 700; }
.generated { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 24px; margin: 12px 0 2px; }
.filters { display: flex; flex-wrap: wrap; gap: 2px 18px; margin: 0 0 12px; }
.generated b, .filters b { font-weight: 400; color: #4A5B68; }
.totals { display: flex; flex-wrap: wrap; gap: 10px; margin: 0 0 12px; break-inside: avoid; }
.totals div { flex: 1 1 0; display: flex; flex-direction: column; padding: 8px 12px; border: 1px solid #D9E1E6; border-radius: 6px; }
.totals b { font-size: 15px; }
.summaries { display: flex; flex-wrap: wrap; gap: 12px 32px; margin: 0 0 12px; }
.summaries section { flex: 1 1 260px; break-inside: avoid; }
table { width: 100%; border-collapse: collapse; }
thead { display: table-header-group; }
th { text-align: left; font-weight: 600; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #4A5B68; border-bottom: 1px solid #12202B; padding: 4px 6px; vertical-align: bottom; }
td { border-bottom: 1px solid #D9E1E6; padding: 4px 6px; vertical-align: top; overflow-wrap: anywhere; min-width: 66px; font-size: 11px; }
tr { break-inside: avoid; }
.num { text-align: right; }
td.num, .whole { white-space: nowrap; }
.detailed td { border-bottom: 0; padding-bottom: 0; }
.detailed + tr { break-before: avoid; }
.subtotal td { text-align: right; font-weight: 700; background: #F5F8FA; }
.empty { padding: 24px 0; text-align: center; color: #4A5B68; }
.note { margin-top: 12px; }
</style>
</head>
<body>
<header class="letterhead">
@if ($sheet->letterhead->logoDataUri !== null)
<img class="logo" alt="Logotipo" src="{{ $sheet->letterhead->logoDataUri }}">
@endif
<div class="clinic">
<span class="clinic-name">{{ $sheet->letterhead->clinicName }}</span>
<span class="muted">{{ $sheet->letterhead->address }}</span>
@if ($sheet->letterhead->phone !== null)
<span class="muted">{{ $sheet->letterhead->phone }}</span>
@endif
</div>
<div class="heading">
<span class="kind">Relatório</span>
<h1>{{ $sheet->title }}</h1>
</div>
</header>
<div class="generated">
<span><b>Gerado por:</b> {{ $sheet->generatedBy }}</span>
<span><b>Data e hora:</b> {{ $sheet->generatedAt }}</span>
</div>
<div class="filters">
@foreach ($sheet->filters as $label => $value)
<span><b>{{ $label }}:</b> {{ $value }}</span>
@endforeach
</div>
<div class="totals">
@foreach ($sheet->totals as $label => $value)
<div><span class="muted">{{ $label }}</span><b>{{ $value }}</b></div>
@endforeach
</div>
@if ($sheet->lines === [])
<div class="empty">Nada encontrado com esses filtros.</div>
@else
@if ($sheet->summaries !== [])
<div class="summaries">
@foreach ($sheet->summaries as $title => $rows)
<section>
<h2>{{ $title }}</h2>
<table>
@foreach ($rows as $row)
<tr><td>{{ $row['label'] }}</td><td class="num">{{ $row['value'] }}</td></tr>
@endforeach
</table>
</section>
@endforeach
</div>
@endif
<table>
<thead><tr>
@foreach ($sheet->columns as $column)
<th @class(['num' => $column['numeric']])>{{ $column['label'] }}</th>
@endforeach
</tr></thead>
<tbody>
@foreach ($sheet->lines as $line)
<tr @class(['detailed' => $line['detail'] !== null])>
@foreach ($line['cells'] as $index => $cell)
<td @class(['num' => $sheet->columns[$index]['numeric'], 'whole' => $sheet->columns[$index]['whole']])>{{ $cell }}</td>
@endforeach
</tr>
@if ($line['detail'] !== null)
<tr><td class="muted" colspan="{{ count($sheet->columns) }}">{{ $line['detail'] }}</td></tr>
@endif
@if ($line['subtotal'] !== null)
<tr class="subtotal"><td colspan="{{ count($sheet->columns) }}">{{ $line['subtotal'] }}</td></tr>
@endif
@endforeach
</tbody>
</table>
@endif
@if ($sheet->note !== null)
<div class="muted note">{{ $sheet->note }}</div>
@endif
</body>
</html>
