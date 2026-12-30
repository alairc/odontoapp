<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLocator;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkToken;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Subscriptions\Contracts\Access\AccountAccess;
use SensitiveParameter;

/**
 * Opens an anamnesis link without a logged-in user (ADR-0004 §5): the token's
 * hash gives the link and clinic IDs, the clinic gives the time zone, and the
 * work runs inside that clinic's tenant, under RLS. A malformed, unknown,
 * expired, used or revoked link, or one of a removed patient or of a suspended
 * account (RN-ASS-064), answers the same
 * ANAMNESIS_LINK_EXPIRED (RN-PRO-017, D-081).
 */
final readonly class AnamnesisLinks
{
    public function __construct(
        private AnamnesisLinkLocator $locator,
        private ClinicDirectory $clinics,
        private ClinicPatients $patients,
        private AnamnesisLinkRepository $links,
        private AccountAccess $access,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @template T
     *
     * @param  callable(AnamnesisLink, string, string): T  $work  receives the open link, the patient's first name and the clinic's trade name
     * @return T
     *
     * @throws DomainException ANAMNESIS_LINK_EXPIRED
     */
    public function open(#[SensitiveParameter] string $token, callable $work): mixed
    {
        $location = $this->locator->locate(AnamnesisLinkToken::fromInput($token)->hash())
            ?? throw AnamnesisLinkToken::expired();

        $clinic = $this->clinics->find($location->clinicId)
            ?? throw AnamnesisLinkToken::expired();

        return $this->tenant->run(new Tenant($clinic->clinicId, $clinic->timeZone), function () use ($location, $clinic, $work): mixed {
            $link = $this->links->get($location->linkId);
            $contact = $this->patients->activeEmailContact($link->patientId());

            // A delinquent account does not harm the patient; a suspended one does stop (RN-ASS-064).
            if ($contact === null || $this->access->current()->suspended || ! $link->opensAt($this->clock->now())) {
                throw AnamnesisLinkToken::expired();
            }

            return $work($link, AnamnesisLinkSettings::firstName($contact['name']), $clinic->tradeName);
        });
    }
}
