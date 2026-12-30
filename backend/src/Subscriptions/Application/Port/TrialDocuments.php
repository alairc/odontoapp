<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

/** The CPFs and CNPJs that already had a trial, in any account (RN-ASS-041). Backoffice only. */
interface TrialDocuments
{
    /** @param  string  $document  without mask */
    public function hadTrial(string $document): bool;
}
