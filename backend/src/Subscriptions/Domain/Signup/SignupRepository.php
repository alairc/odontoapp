<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface SignupRepository
{
    public function add(Signup $signup): void;

    /** One request still without a confirmed e-mail: all the site ever reads (ADR-0013 §8). */
    public function findUnconfirmed(Uuid $id): ?Signup;

    /** Whether a request in analysis has this document or this e-mail (RN-ASS-022). */
    public function isTaken(string $document, string $email): bool;

    /**
     * The site confirms the e-mail or renews the link.
     *
     * @throws DomainException SIGNUP_NOT_POSSIBLE when another request with the document or the e-mail was confirmed first; VERSION_CONFLICT
     */
    public function saveUnconfirmed(Signup $signup): void;

    /**
     * One request in analysis, locked until the end of the transaction (backoffice).
     *
     * @throws DomainException SIGNUP_NOT_FOUND
     */
    public function getPending(Uuid $id): Signup;

    /** The decision on a request in analysis (backoffice). */
    public function saveDecision(Signup $signup): void;

    /** @return list<Uuid> the requests confirmed at this instant or before, and not decided */
    public function pendingConfirmedUntil(DateTimeImmutable $instant): array;

    /** @return int requests never confirmed, made at this instant or before, deleted (RN-ASS-021) */
    public function deleteUnconfirmedUntil(DateTimeImmutable $instant): int;

    /** @return int refused and expired requests, decided at this instant or before, whose data were erased (RN-ASS-032) */
    public function eraseDecidedUntil(DateTimeImmutable $instant): int;
}
