<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Receipts;

use OdontoApp\Shared\Application\Documents\Letterhead;

/** What the receipt of a payment prints (RN-FIN-016, D-088), every text ready. */
final readonly class ReceiptSheet
{
    /**
     * @param  string  $amount  "R$ 150,00"
     * @param  string  $text  "Recebemos de … a quantia de … referente ao plano …"
     * @param  string|null  $guardian  "Paciente menor de idade. Responsável legal: …", for a minor with a guardian on record
     * @param  string  $issuer  "Clínica Sorriso Vivo Ltda · CNPJ 12.345.678/0001-95"
     * @param  string  $placeAndDate  "{cidade}, dd/mm/aaaa", the day of the payment
     */
    public function __construct(
        public Letterhead $letterhead,
        public string $amount,
        public string $text,
        public ?string $guardian,
        public string $clinicName,
        public string $issuer,
        public string $placeAndDate,
    ) {}
}
