<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

use OdontoApp\Shared\Application\Documents\Letterhead;

/** What an exam request prints (RN-PRO-022), with the data as they are now. */
final readonly class ExamRequestSheet
{
    /**
     * @param  string  $date  the day of the request, "dd/mm/aaaa"
     * @param  list<string>  $exams  in the order they were marked
     * @param  string  $placeAndDate  "{cidade}, dd/mm/aaaa"
     */
    public function __construct(
        public Letterhead $letterhead,
        public string $patientName,
        public string $date,
        public array $exams,
        public ?string $note,
        public Signature $signature,
        public string $placeAndDate,
    ) {}
}
