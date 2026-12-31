<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ResendSignupLink;

use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;
use OdontoApp\Subscriptions\Domain\Signup\SignupToken;

/** Another link, always to the e-mail of the request (RN-ASS-021). The earlier one stops working. */
#[NoPermissionRequired(reason: 'Public: it only e-mails the address the request already has (RN-ASS-021).')]
final readonly class ResendSignupLink
{
    public function __construct(
        private SignupRepository $signups,
        private SignupMailer $mailer,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return bool false when the e-mail did not go out (RN-NOT-006)
     *
     * @throws DomainException SIGNUP_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Uuid $signupId): bool
    {
        $token = SignupToken::generate();

        $signup = $this->transactions->transactional(function () use ($signupId, $token): Signup {
            $signup = $this->signups->findUnconfirmed($signupId) ?? throw Signup::notFound();
            $signup->renewLink($token->hash(), $this->clock->now());
            $this->signups->saveUnconfirmed($signup);

            return $signup;
        });

        return $this->mailer->confirmation($signup, $token);
    }
}
