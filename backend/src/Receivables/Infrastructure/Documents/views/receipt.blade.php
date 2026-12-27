{{-- The receipt of a payment (RN-FIN-016, D-088): who paid, the amount in figures and in words, the plan and the installment; the clinic signs. --}}
@extends('documents::layout')
@section('title', 'Recibo')
@section('style')
.amount { align-self: flex-end; font-size: calc(var(--s) * 14px); font-weight: 700; border: 1px solid #12202B; padding: calc(var(--s) * 4px) calc(var(--s) * 10px); }
.text { line-height: 1.6; text-align: justify; }
@endsection
@section('body')
<h1>RECIBO</h1>
<span class="amount">{{ $sheet->amount }}</span>
<p class="text">{{ $sheet->text }}</p>
@if ($sheet->guardian !== null)
<p class="text">{{ $sheet->guardian }}</p>
@endif
@endsection
@section('signature')
<div class="signature">
<span class="line"></span>
<span class="name">{{ $sheet->clinicName }}</span>
<span class="detail">{{ $sheet->issuer }}</span>
</div>
@endsection
