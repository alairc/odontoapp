<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

/**
 * The filters of the list of accounts, already checked (RN-FIN-023): the
 * situation (open, settled, overdue), a period of due dates or of payments
 * ("Y-m-d", either end open), patient, number, table and responsible; and,
 * for the search, the patients and plans it found (null: no search). Today,
 * in the clinic, says what is overdue (RN-FIN-020).
 */
final readonly class AccountCriteria
{
    /**
     * @param  list<string>|null  $searchPatientIds
     * @param  list<string>|null  $searchPlanIds
     */
    public function __construct(
        public string $today,
        public ?string $status = null,
        public ?string $period = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $patientId = null,
        public ?string $number = null,
        public ?string $priceTableId = null,
        public ?string $responsibleId = null,
        public ?array $searchPatientIds = null,
        public ?array $searchPlanIds = null,
        public int $limit = 25,
        public int $offset = 0,
    ) {}
}
