<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

/**
 * The filters of the list of accounts as typed (RN-FIN-023, D-052):
 * situation, period of due dates or of payments, patient, number, table,
 * responsible, text searched in the patient's name or the procedures, and
 * the page.
 */
final readonly class AccountFilters
{
    public function __construct(
        public ?string $status = null,
        public ?string $period = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $patientId = null,
        public ?string $number = null,
        public ?string $priceTableId = null,
        public ?string $responsibleId = null,
        public ?string $search = null,
        public int $page = 1,
    ) {}
}
