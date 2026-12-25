{{-- Exam request (RN-PRO-022), with the header, patient row and footer of the prototype ReceitaImpressao. --}}
@extends('clinical-documents::layout')
@section('title', 'Solicitação de exames')
@section('style')
.exams { margin: 0; padding-left: calc(var(--s) * 18px); display: flex; flex-direction: column; gap: calc(var(--s) * 4px); line-height: 1.45; }
.note { display: flex; flex-direction: column; gap: calc(var(--s) * 4px); line-height: 1.45; white-space: pre-line; }
@endsection
@section('body')
<div class="patient-row"><span><b>Paciente:</b> {{ $sheet->patientName }}</span><span>{{ $sheet->date }}</span></div>
<h1>SOLICITAÇÃO DE EXAMES</h1>
<ol class="exams">
@foreach ($sheet->exams as $exam)
<li>{{ $exam }}</li>
@endforeach
</ol>
@if ($sheet->note !== null)
<section class="note"><b>Observação</b><span>{{ $sheet->note }}</span></section>
@endif
@endsection
