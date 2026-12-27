{{-- The PDF of a plan (RN-PLA-022, D-088): items with tooth or region, values, discount, payment terms, validity and the line the patient signs. --}}
@extends('documents::layout')
@section('title', $sheet->title === 'ORÇAMENTO' ? 'Orçamento' : 'Plano de tratamento')
@section('style')
.totals { margin-left: auto; display: flex; flex-direction: column; gap: calc(var(--s) * 2px); min-width: 45%; }
.totals div { display: flex; justify-content: space-between; gap: calc(var(--s) * 12px); }
.totals .total { font-weight: 700; font-size: calc(var(--s) * 12px); border-top: 1px solid #12202B; padding-top: calc(var(--s) * 3px); }
.cancelled td { color: #4A5B68; text-decoration: line-through; }
section { display: flex; flex-direction: column; gap: calc(var(--s) * 4px); line-height: 1.45; break-inside: avoid; }
.notes { white-space: pre-line; }
@endsection
@section('body')
<div class="patient-row"><span><b>Paciente:</b> {{ $sheet->patientName }}</span><span>{{ $sheet->date }}</span></div>
<h1>{{ $sheet->title }} Nº {{ $sheet->number }}</h1>
<div><b>Responsável:</b> {{ $sheet->responsible }}</div>
<table>
<thead><tr><th>Procedimento</th><th>Dente / região</th><th class="num">Qtd.</th><th class="num">Valor unit.</th><th class="num">Total</th></tr></thead>
<tbody>
@foreach ($sheet->lines as $line)
<tr @if ($line->cancelled) class="cancelled" @endif><td>{{ $line->description }}@if ($line->cancelled) (cancelado)@endif</td><td>{{ $line->place }}</td><td class="num">{{ $line->quantity }}</td><td class="num">{{ $line->unitPrice }}</td><td class="num">{{ $line->total }}</td></tr>
@endforeach
</tbody>
</table>
<div class="totals">
<div><span>Subtotal</span><span>{{ $sheet->subtotal }}</span></div>
@if ($sheet->discount !== null)
<div><span>{{ $sheet->discount }}</span><span>- {{ $sheet->discountAmount }}</span></div>
@endif
<div class="total"><span>Valor do plano</span><span>{{ $sheet->total }}</span></div>
</div>
<section>
<h2>{{ $sheet->conditionsTitle }}</h2>
@if ($sheet->installments === [])
<span>{{ $sheet->cash }}</span>
@else
<table>
<thead><tr><th>Parcela</th><th>Vencimento</th><th>Forma</th><th class="num">Valor</th></tr></thead>
<tbody>
@foreach ($sheet->installments as $installment)
<tr @if ($installment->cancelled) class="cancelled" @endif><td>{{ $installment->label }}@if ($installment->cancelled) (cancelada)@endif</td><td>{{ $installment->dueDate }}</td><td>{{ $installment->method }}</td><td class="num">{{ $installment->amount }}</td></tr>
@endforeach
</tbody>
</table>
@endif
</section>
@if ($sheet->validity !== null)
<div>{{ $sheet->validity }}</div>
@endif
@if ($sheet->notes !== null)
<section><h2>Observação</h2><span class="notes">{{ $sheet->notes }}</span></section>
@endif
@endsection
@section('signature')
<div class="signature">
<span class="line"></span>
<span class="name">{{ $sheet->patientName }}</span>
<span class="detail">Assinatura do(a) paciente</span>
</div>
@endsection
