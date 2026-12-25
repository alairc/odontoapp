{{-- Prescription (RN-PRO-042), as the prototype ReceitaImpressao: internal and external use in sections of their own (CA-PRO-004). --}}
@extends('clinical-documents::layout')
@section('title', 'Receita')
@section('style')
.use { display: flex; flex-direction: column; gap: calc(var(--s) * 8px); }
.use h2 { margin: 0; font-size: calc(var(--s) * 12px); font-weight: 700; text-decoration: underline; }
.item { display: flex; flex-direction: column; gap: calc(var(--s) * 2px); line-height: 1.45; break-inside: avoid; }
.item .posology { padding-left: calc(var(--s) * 14px); white-space: pre-line; }
.guidance { display: flex; flex-direction: column; gap: calc(var(--s) * 4px); line-height: 1.45; white-space: pre-line; }
@endsection
@section('body')
<div class="patient-row"><span><b>Paciente:</b> {{ $sheet->patientName }}</span><span>{{ $sheet->date }}</span></div>
<h1>RECEITA</h1>
@foreach (['Uso interno' => $sheet->internal, 'Uso externo' => $sheet->external] as $title => $items)
@if ($items !== [])
<section class="use">
<h2>{{ $title }}</h2>
@foreach ($items as $n => $item)
<div class="item"><span><b>{{ $n + 1 }}.</b> {{ $item->line }}</span>@if ($item->posology !== null)<span class="posology">{{ $item->posology }}</span>@endif</div>
@endforeach
</section>
@endif
@endforeach
@if ($sheet->guidance !== null)
<section class="guidance"><b>Orientações</b><span>{{ $sheet->guidance }}</span></section>
@endif
@endsection
