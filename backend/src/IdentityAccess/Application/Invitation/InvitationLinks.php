<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Invitation;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Port\InvitationLocator;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\InvitationToken;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use SensitiveParameter;

/**
 * Opens an invitation link without a logged-in user (ADR-0004 §5): the token's
 * hash gives the invitation and clinic IDs, the clinic gives the time zone, and
 * the work runs inside that clinic's tenant, under RLS.
 */
final readonly class InvitationLinks
{
    public function __construct(
        private InvitationLocator $locator,
        private ClinicDirectory $clinics,
        private InvitationRepository $invitations,
        private TenantContext $tenant,
    ) {}

    /**
     * @template T
     *
     * @param  callable(Invitation, string): T  $work  receives the invitation and the clinic's trade name
     * @return T
     *
     * @throws DomainException INVITATION_NOT_FOUND for a malformed or unknown token
     */
    public function open(#[SensitiveParameter] string $token, callable $work): mixed
    {
        $location = $this->locator->locate(InvitationToken::fromInput($token)->hash())
            ?? throw InvitationToken::notFound();

        $clinic = $this->clinics->find($location->clinicId)
            ?? throw InvitationToken::notFound();

        return $this->tenant->run(
            new Tenant($clinic->clinicId, $clinic->timeZone),
            fn (): mixed => $work($this->invitations->get($location->invitationId), $clinic->tradeName),
        );
    }
}
