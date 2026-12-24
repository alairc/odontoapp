<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Aggregate;

use InvalidArgumentException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Event\DomainEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Base of every aggregate (ADR-0001 §6 and §7).
 *
 * - State changes only through the aggregate's own methods, which record the
 *   events that the repository releases after saving.
 * - The version supports optimistic locking: 0 means never saved; the repository
 *   writes with "WHERE version = :version" and then calls markPersisted(). A
 *   PATCH carries the version the client saw, checked by assertVersion() (409).
 */
abstract class AggregateRoot
{
    /** @var list<DomainEvent> */
    private array $pendingEvents = [];

    private int $version = 0;

    abstract public function id(): Uuid;

    final public function version(): int
    {
        return $this->version;
    }

    /**
     * @throws DomainException conflict when the client edited an older version
     */
    final public function assertVersion(int $expected): void
    {
        if ($expected !== $this->version) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }
    }

    /** Called by the repository after a successful write. */
    final public function markPersisted(): void
    {
        $this->version++;
    }

    /**
     * Events recorded since the last release, oldest first; the list is emptied.
     *
     * @return list<DomainEvent>
     */
    final public function releaseEvents(): array
    {
        $events = $this->pendingEvents;
        $this->pendingEvents = [];

        return $events;
    }

    /**
     * Events recorded and not yet released, without emptying the list.
     *
     * @return list<DomainEvent>
     */
    final public function pendingEvents(): array
    {
        return $this->pendingEvents;
    }

    /** Used by the subclass's factory that rebuilds the aggregate from storage. */
    final protected function restoreVersion(int $version): void
    {
        if ($version < 1) {
            throw new InvalidArgumentException("A stored aggregate has version 1 or more, got {$version}.");
        }

        $this->version = $version;
    }

    final protected function recordThat(DomainEvent $event): void
    {
        if (! $event->aggregateId->equals($this->id())) {
            throw new InvalidArgumentException('An aggregate only records its own events.');
        }

        $this->pendingEvents[] = $event;
    }
}
