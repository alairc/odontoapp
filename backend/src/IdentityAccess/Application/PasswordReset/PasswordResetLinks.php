<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\PasswordReset;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetLocator;
use OdontoApp\IdentityAccess\Domain\PasswordReset;
use OdontoApp\IdentityAccess\Domain\PasswordResetRepository;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordResetToken;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use SensitiveParameter;

/**
 * Opens the link of a password reset: finds it by the token's hash, enters the
 * tenant of its clinic and hands over the link and its user. A removed user's
 * link no longer works (RN-IAM-036).
 */
final readonly class PasswordResetLinks
{
    public function __construct(
        private PasswordResetLocator $locator,
        private ClinicDirectory $clinics,
        private PasswordResetRepository $resets,
        private UserRepository $users,
        private TenantContext $tenant,
    ) {}

    /**
     * @template T
     *
     * @param  callable(PasswordReset, User): T  $work
     * @return T
     *
     * @throws DomainException PASSWORD_RESET_NOT_FOUND for a malformed or unknown token, PASSWORD_RESET_INVALID for a removed user
     */
    public function open(#[SensitiveParameter] string $token, callable $work): mixed
    {
        $location = $this->locator->locate(PasswordResetToken::fromInput($token)->hash())
            ?? throw PasswordResetToken::notFound();

        $clinic = $this->clinics->find($location['clinic_id'])
            ?? throw PasswordResetToken::notFound();

        return $this->tenant->run(new Tenant($clinic->clinicId, $clinic->timeZone), function () use ($location, $work): mixed {
            $reset = $this->resets->get($location['reset_id']);
            $user = $this->users->get($reset->userId());

            if (! $user->isActive()) {
                throw PasswordReset::invalid();
            }

            return $work($reset, $user);
        });
    }
}
