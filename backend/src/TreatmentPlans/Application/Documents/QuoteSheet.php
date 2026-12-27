<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Documents;

use OdontoApp\Shared\Application\Documents\Letterhead;

/**
 * What the PDF of a plan prints (RN-PLA-022, D-088), every text ready:
 * the quote of a draft or refused plan, or the plan as approved.
 */
final readonly class QuoteSheet
{
    /**
     * @param  string  $title  "ORÇAMENTO" or "PLANO DE TRATAMENTO"
     * @param  string  $date  the day of the plan, "dd/mm/aaaa"
     * @param  string  $responsible  "Maria Teles · CRO-SP 12345", without the CRO when there is none
     * @param  list<QuoteLine>  $lines
     * @param  string|null  $discount  "Desconto (10%)" or "Desconto"; null without discount
     * @param  string  $conditionsTitle  "Condições de pagamento propostas" or "Condições de pagamento"
     * @param  list<QuoteInstallment>  $installments  empty when the plan is paid in cash
     * @param  string|null  $cash  "À vista: R$ 300,00" when there are no installments
     * @param  string|null  $validity  "Validade: 30 dias, até 23/01/2027." for a quote
     * @param  string  $placeAndDate  "{cidade}, dd/mm/aaaa"
     */
    public function __construct(
        public Letterhead $letterhead,
        public string $title,
        public string $number,
        public string $patientName,
        public string $date,
        public string $responsible,
        public array $lines,
        public string $subtotal,
        public ?string $discount,
        public ?string $discountAmount,
        public string $total,
        public string $conditionsTitle,
        public array $installments,
        public ?string $cash,
        public ?string $validity,
        public ?string $notes,
        public string $placeAndDate,
    ) {}
}
