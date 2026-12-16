<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\PasswordReset;

use OdontoApp\IdentityAccess\Domain\PasswordReset;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * Tells the screen whether a reset link still works, before the person types a
 * new password (RN-IAM-035). Answers only the first name of the user.
 */
#[NoPermissionRequired(reason: 'The reset token is the credential (RN-IAM-035).')]
final readonly class InspectPasswordReset
{
    public function __construct(
        private PasswordResetLinks $links,
        private Clock $clock,
    ) {}

    /**
     * @return string the first name of the user
     *
     * @throws DomainException PASSWORD_RESET_NOT_FOUND or PASSWORD_RESET_INVALID
     */
    public function handle(#[SensitiveParameter] string $token): string
    {
        return $this->links->open($token, function (PasswordReset $reset, User $user): string {
            $reset->assertUsable($this->clock->now());

            return explode(' ', $user->profile()->name->value)[0];
        });
    }
}
