{{-- A clinical document (RN-PRO-044), laid out as the accepted prototypes (D-079). Nothing loads from outside (ADR-0008 §3). --}}
@php($a4 = $paper === \OdontoApp\Shared\Domain\Document\PaperSize::A4)
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
:root { --s: {{ $a4 ? '1.4142' : '1' }}; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #FFFFFF; }
body { font-family: 'IBM Plex Sans', 'Noto Sans', 'DejaVu Sans', 'Liberation Sans', Arial, sans-serif; color: #12202B; font-size: calc(var(--s) * 12px); }
.sheet { min-height: {{ $a4 ? '275mm' : '188mm' }}; display: flex; flex-direction: column; gap: calc(var(--s) * 14px); }
.letterhead { display: flex; gap: calc(var(--s) * 14px); align-items: center; padding-bottom: calc(var(--s) * 12px); border-bottom: 1px solid #12202B; }
.logo { width: calc(var(--s) * 56px); height: calc(var(--s) * 56px); object-fit: contain; flex-shrink: 0; }
.clinic { display: flex; flex-direction: column; gap: calc(var(--s) * 2px); }
.clinic-name { font-size: calc(var(--s) * 15px); font-weight: 700; }
.clinic-line { font-size: calc(var(--s) * 10px); line-height: 1.4; color: #4A5B68; }
.patient-row { display: flex; justify-content: space-between; gap: calc(var(--s) * 12px); }
h1 { margin: 0; font-size: calc(var(--s) * 16px); font-weight: 700; letter-spacing: 0.04em; text-align: center; }
.spacer { flex: 1; }
.signature { display: flex; flex-direction: column; align-items: center; gap: calc(var(--s) * 3px); break-inside: avoid; }
.signature .line { width: calc(var(--s) * 240px); height: 1px; background: #12202B; margin: calc(var(--s) * 28px) 0 calc(var(--s) * 4px); }
.signature .name { font-size: calc(var(--s) * 12px); font-weight: 600; }
.signature .license { font-size: calc(var(--s) * 11px); color: #4A5B68; }
footer { font-size: calc(var(--s) * 9px); color: #4A5B68; text-align: center; border-top: 1px solid #D9E1E6; padding-top: calc(var(--s) * 6px); }
@yield('style')
</style>
</head>
<body>
<div class="sheet">
<header class="letterhead">
@if ($sheet->letterhead->logoDataUri !== null)
<img class="logo" alt="Logotipo" src="{{ $sheet->letterhead->logoDataUri }}">
@endif
<div class="clinic">
<span class="clinic-name">{{ $sheet->letterhead->clinicName }}</span>
<span class="clinic-line">{{ $sheet->letterhead->address }}</span>
@if ($sheet->letterhead->phone !== null)
<span class="clinic-line">{{ $sheet->letterhead->phone }}</span>
@endif
</div>
</header>
@yield('body')
<div class="spacer"></div>
<div class="signature">
<span class="line"></span>
<span class="name">{{ $sheet->signature->name }}</span>
<span class="license">{{ $sheet->signature->license }}</span>
</div>
<footer>{{ $sheet->placeAndDate }} · documento emitido pelo OdontoApp</footer>
</div>
</body>
</html>
