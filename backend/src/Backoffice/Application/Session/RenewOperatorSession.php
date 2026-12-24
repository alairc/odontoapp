<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use DateInterval;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Runs at every request of a logged-in operator (RN-BKO-007): the session ends
 * after 30 minutes without a request, and 8 hours after the login whatever
 * happens. Otherwise the request counts as activity.
 */
#[NoPermissionRequired(reason: 'Keeps or ends only the session of the operator itself (RN-BKO-007).')]
final readonly class RenewOperatorSession
{
    public const int IDLE_MINUTES = 30;

    public const int ABSOLUTE_MINUTES = 8 * 60;

    public function __construct(
        private OperatorSession $session,
        private LogOutOperator $logOut,
        private Clock $clock,
    ) {}

    /**
     * @return bool false when the session ended now (or there was none)
     */
    public function handle(?string $ip): bool
    {
        $now = $this->clock->now();
        $loggedInAt = $this->session->loggedInAt();
        $lastActivityAt = $this->session->lastActivityAt();

        if ($this->session->operator() === null || $loggedInAt === null || $lastActivityAt === null) {
            return false;
        }

        $why = match (true) {
            $now >= $loggedInAt->add(new DateInterval('PT'.self::ABSOLUTE_MINUTES.'M')) => 'absolute',
            $now >= $lastActivityAt->add(new DateInterval('PT'.self::IDLE_MINUTES.'M')) => 'idle',
            default => null,
        };

        if ($why !== null) {
            $this->logOut->handle($ip, $why);

            return false;
        }

        $this->session->touch($now);

        return true;
    }
}
