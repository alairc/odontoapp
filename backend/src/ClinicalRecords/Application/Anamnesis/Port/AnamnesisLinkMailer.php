<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis\Port;

interface AnamnesisLinkMailer
{
    /** @return bool false when the e-mail did not go out; the link stays valid (RN-NOT-006) */
    public function send(AnamnesisLinkLetter $letter): bool;
}
