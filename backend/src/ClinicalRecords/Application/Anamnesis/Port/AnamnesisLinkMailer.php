<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis\Port;

interface AnamnesisLinkMailer
{
    public function send(AnamnesisLinkLetter $letter): void;
}
