<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Records what the use cases ask of the session, for tests without HTTP. */
final class RecordingSessionAuthenticator implements SessionAuthenticator
{
    /** @var list<string> "start:<id>", "refresh:<id>" or "end" */
    public array $calls = [];

    public ?DateTimeImmutable $startedAt = null;

    public static function bind(): self
    {
        $session = new self;
        app()->instance(SessionAuthenticator::class, $session);

        return $session;
    }

    public function start(Uuid $userId): void
    {
        $this->calls[] = "start:{$userId->value}";
    }

    public function refresh(Uuid $userId): void
    {
        $this->calls[] = "refresh:{$userId->value}";
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function end(): void
    {
        $this->calls[] = 'end';
    }
}
