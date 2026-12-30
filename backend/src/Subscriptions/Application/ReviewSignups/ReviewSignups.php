<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ReviewSignups;

use DateTimeImmutable;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;

/**
 * The deadlines of the requests, once a day: 30 days in analysis expire like a
 * refusal (RN-ASS-033), 7 days without a confirmed e-mail delete the request
 * (RN-ASS-021), and 90 days after a refusal its data are erased (RN-ASS-032).
 */
#[NoPermissionRequired(reason: 'Run only by the daily routine, with no user (RN-ASS-033).')]
final readonly class ReviewSignups
{
    public function __construct(
        private SignupRepository $signups,
        private SignupMailer $mailer,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function handle(): ReviewedSignups
    {
        $now = $this->clock->now();
        $expired = 0;

        foreach ($this->signups->pendingConfirmedUntil($now->modify('-'.Signup::PENDING_DAYS.' days')) as $signupId) {
            $expired += $this->expire($signupId, $now) ? 1 : 0;
        }

        return new ReviewedSignups(
            $expired,
            $this->signups->deleteUnconfirmedUntil($now->modify('-'.Signup::UNCONFIRMED_DAYS.' days')),
            $this->signups->eraseDecidedUntil($now->modify('-'.Signup::DATA_DAYS.' days')),
        );
    }

    private function expire(Uuid $signupId, DateTimeImmutable $now): bool
    {
        return $this->transactions->transactional(function () use ($signupId, $now): bool {
            $signup = $this->signups->getPending($signupId);

            if (! $signup->expire($now)) {
                return false;
            }

            $this->signups->saveDecision($signup);
            $this->mailer->refused($signup);

            return true;
        });
    }
}
