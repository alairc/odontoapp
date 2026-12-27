<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis\Port;

/**
 * Resolves the clinic of an anamnesis link without a logged-in user
 * (ADR-0004 §5): only the IDs come out; the link itself is then read inside
 * the clinic's tenant, under RLS.
 */
interface AnamnesisLinkLocator
{
    public function locate(string $tokenHash): ?AnamnesisLinkLocation;
}
