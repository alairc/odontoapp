<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ConfirmSignup;

use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Application\RequestSignup\SignupAvailability;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;
use OdontoApp\Subscriptions\Domain\Signup\SignupToken;
use SensitiveParameter;

/**
 * The link of the e-mail (RN-ASS-021): the request goes to analysis and the
 * titular is told so (RN-ASS-024). The document and the e-mail are asked about
 * again: another request may have been confirmed since (CA-ASS-018).
 */
#[NoPermissionRequired(reason: 'Public: the link sent to the e-mail is the proof (RN-ASS-021).')]
final readonly class ConfirmSignup
{
    public function __construct(
        private SignupRepository $signups,
        private SignupAvailability $availability,
        private SignupMailer $mailer,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException SIGNUP_LINK_INVALID, SIGNUP_LINK_EXPIRED, SIGNUP_NOT_POSSIBLE or VERSION_CONFLICT
     */
    public function handle(Uuid $signupId, #[SensitiveParameter] string $token): void
    {
        $this->transactions->transactional(function () use ($signupId, $token): void {
            $signup = $this->signups->findUnconfirmed($signupId) ?? throw Signup::linkInvalid();
            $signup->confirm(SignupToken::hashOf($token), $this->clock->now());
            $this->availability->assertAvailable($signup->clinic()->document, $signup->titular()->email);

            $this->signups->saveUnconfirmed($signup);
            $this->mailer->received($signup);
        });
    }
}
