<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure\Auth;

use DateInterval;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use LogicException;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The backoffice session on Laravel's session and the "backoffice" guard. The
 * session store and the guard belong to the request, so they are resolved at
 * each call. Times are kept as Unix seconds given by the Clock of the use case.
 */
final readonly class LaravelOperatorSession implements OperatorSession
{
    public const string GUARD = 'backoffice';

    /** A login in progress is forgotten after 10 minutes without the next step. */
    public const int PENDING_MINUTES = 10;

    private const string PENDING_OPERATOR = 'backoffice.pending_operator';

    private const string PENDING_AT = 'backoffice.pending_at';

    private const string LOGGED_IN_AT = 'backoffice.logged_in_at';

    private const string LAST_ACTIVITY_AT = 'backoffice.last_activity_at';

    public function __construct(private Container $container) {}

    public function beginLogin(Uuid $operatorId, DateTimeImmutable $at): void
    {
        $this->session()->put([self::PENDING_OPERATOR => $operatorId->value, self::PENDING_AT => $at->getTimestamp()]);
    }

    public function pendingOperator(DateTimeImmutable $now): ?Uuid
    {
        $operatorId = $this->session()->get(self::PENDING_OPERATOR);
        $at = $this->session()->get(self::PENDING_AT);

        if (! is_string($operatorId) || ! is_int($at)) {
            return null;
        }

        $limit = $now->sub(new DateInterval('PT'.self::PENDING_MINUTES.'M'))->getTimestamp();

        if ($at <= $limit) {
            $this->session()->forget([self::PENDING_OPERATOR, self::PENDING_AT]);

            return null;
        }

        return self::uuid($operatorId);
    }

    public function completeLogin(Uuid $operatorId, DateTimeImmutable $at): void
    {
        $user = $this->container->make(OperatorUserProvider::class)->retrieveById($operatorId->value)
            ?? throw new LogicException('Only an active operator with a second factor logs in.');

        $session = $this->session();
        $session->forget([self::PENDING_OPERATOR, self::PENDING_AT]);
        // The guard moves the session to a new ID (no fixation).
        $this->guard()->login($user);
        $session->put([self::LOGGED_IN_AT => $at->getTimestamp(), self::LAST_ACTIVITY_AT => $at->getTimestamp()]);
    }

    public function operator(): ?Uuid
    {
        $id = $this->guard()->id();

        return is_string($id) ? self::uuid($id) : null;
    }

    public function loggedInAt(): ?DateTimeImmutable
    {
        return self::instant($this->session()->get(self::LOGGED_IN_AT));
    }

    public function lastActivityAt(): ?DateTimeImmutable
    {
        return self::instant($this->session()->get(self::LAST_ACTIVITY_AT));
    }

    public function touch(DateTimeImmutable $at): void
    {
        $this->session()->put(self::LAST_ACTIVITY_AT, $at->getTimestamp());
    }

    public function end(): void
    {
        $guard = $this->guard();

        if ($guard->check()) {
            $guard->logout();
        }

        $session = $this->session();
        $session->forget([self::PENDING_OPERATOR, self::PENDING_AT, self::LOGGED_IN_AT, self::LAST_ACTIVITY_AT]);
        $session->invalidate();
        $session->regenerateToken();
    }

    private function guard(): StatefulGuard
    {
        $guard = $this->container->make(AuthFactory::class)->guard(self::GUARD);

        if (! $guard instanceof StatefulGuard) {
            throw new LogicException('The backoffice guard is a session guard.');
        }

        return $guard;
    }

    private function session(): Session
    {
        return $this->container->make('session.store');
    }

    private static function uuid(string $value): ?Uuid
    {
        try {
            return new Uuid($value);
        } catch (DomainException) {
            return null;
        }
    }

    private static function instant(mixed $seconds): ?DateTimeImmutable
    {
        $instant = is_int($seconds) ? DateTimeImmutable::createFromFormat('U', (string) $seconds) : false;

        return $instant === false ? null : $instant;
    }
}
