{{-- Certificate (RN-PRO-043), as the prototype AtestadoImpressao. --}}
@extends('clinical-documents::layout')
@section('title', 'Atestado')
@section('style')
h1.certificate { margin: calc(var(--s) * 24px) 0 calc(var(--s) * 8px); font-size: calc(var(--s) * 18px); }
.text { margin: 0; font-size: calc(var(--s) * 13px); line-height: 1.8; text-align: justify; }
.consent { display: flex; flex-direction: column; align-items: center; gap: calc(var(--s) * 3px); margin-top: calc(var(--s) * 18px); break-inside: avoid; }
.consent .line { width: calc(var(--s) * 240px); height: 1px; background: #12202B; margin: calc(var(--s) * 28px) 0 calc(var(--s) * 4px); }
.consent .caption { font-size: calc(var(--s) * 11px); }
@endsection
@section('body')
<h1 class="certificate">ATESTADO</h1>
<p class="text">{{ $sheet->text }}</p>
@if ($sheet->withCid)
<div class="consent">
<span class="caption">Autorizo a inclusão do CID neste atestado.</span>
<span class="line"></span>
<span class="caption">Assinatura do(a) paciente</span>
</div>
@endif
@endsection
