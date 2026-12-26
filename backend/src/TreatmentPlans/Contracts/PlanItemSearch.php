<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts;

/**
 * The plans of the current clinic searched by their items, for other modules
 * (rule 1): the list of accounts searches by procedure (RN-FIN-023).
 */
interface PlanItemSearch
{
    /**
     * The ids of the plans approved, then or since, with an item whose description contains
     * the text, without accents or case; at most `limit` of them.
     *
     * @return list<string>
     */
    public function approvedWithItemContaining(string $text, int $limit): array;
}
