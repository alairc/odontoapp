<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Session\Session;
use LogicException;
use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The application session on Laravel's "web" session guard, which Sanctum makes
 * stateful for the SPA (ADR-0002 §1). The only place that logs a user in (S-01).
 */
final readonly class LaravelSessionAuthenticator implements SessionAuthenticator
{
    public const string GUARD = 'web';

    public function __construct(
        private AuthFactory $auth,
        private IdentityUserProvider $users,
        private Session $session,
    ) {}

    public function start(Uuid $userId): void
    {
        // login() moves the session to a new ID and stores the password hash
        // that AuthenticateSession compares on every request.
        $this->guard()->login($this->user($userId));
        $this->session->regenerateToken();
    }

    public function refresh(Uuid $userId): void
    {
        $guard = $this->guard();

        if ($guard->id() !== $userId->value) {
            return;
        }

        $user = $this->user($userId);
        $guard->setUser($user);
        $this->session->put('password_hash_'.self::GUARD, $guard->hashPasswordForCookie($user->getAuthPassword()));
    }

    public function end(): void
    {
        $guard = $this->guard();

        if ($guard->check()) {
            $guard->logoutCurrentDevice();
        }

        $this->session->invalidate();
        $this->session->regenerateToken();
    }

    private function guard(): SessionGuard
    {
        $guard = $this->auth->guard(self::GUARD);

        if (! $guard instanceof SessionGuard) {
            throw new LogicException('The application guard must be a session guard (ADR-0002 §1).');
        }

        return $guard;
    }

    private function user(Uuid $userId): SessionUser
    {
        return $this->users->retrieveById($userId->value)
            ?? throw new LogicException('A user who has just been authenticated must exist.');
    }
}
