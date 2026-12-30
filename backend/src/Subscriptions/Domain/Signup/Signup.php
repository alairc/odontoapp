<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A sign-up of the site (RN-ASS-020 to RN-ASS-034, ADR-0013 §2): a request, not
 * an account. The clinic and the titular are born when an operator approves it.
 *
 * It goes to analysis, and holds its document, only after the e-mail is
 * confirmed. Every limit of time is checked here, so a late routine never lets
 * an old request through.
 */
final class Signup extends AggregateRoot
{
    /** RN-ASS-021: how long the link of the e-mail works. */
    public const int LINK_HOURS = 24;

    /** RN-ASS-021: a request not confirmed is deleted. */
    public const int UNCONFIRMED_DAYS = 7;

    /** RN-ASS-033: a pending request expires, counted from the confirmation. */
    public const int PENDING_DAYS = 30;

    /** RN-ASS-032: the data of a refused or expired request are erased, counted from the decision. */
    public const int DATA_DAYS = 90;

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $planId,
        private readonly SignupClinic $clinic,
        private readonly SignupContact $titular,
        private readonly AcceptedTerms $terms,
        private SignupStatus $status,
        private string $tokenHash,
        private DateTimeImmutable $linkExpiresAt,
        private readonly DateTimeImmutable $requestedAt,
        private ?DateTimeImmutable $confirmedAt,
        private ?DateTimeImmutable $decidedAt,
        private ?Uuid $decidedBy,
        private ?string $rejectionReason,
        private ?Uuid $accountId,
        private DateTimeImmutable $updatedAt,
    ) {}

    public static function request(Uuid $id, Uuid $planId, SignupClinic $clinic, SignupContact $titular, AcceptedTerms $terms, string $tokenHash, DateTimeImmutable $now): self
    {
        return new self($id, $planId, $clinic, $titular, $terms, SignupStatus::Unconfirmed, $tokenHash, self::linkExpiry($now), $now, null, null, null, null, null, $now);
    }

    /** Rebuilds a stored request (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $planId,
        SignupClinic $clinic,
        SignupContact $titular,
        AcceptedTerms $terms,
        SignupStatus $status,
        string $tokenHash,
        DateTimeImmutable $linkExpiresAt,
        DateTimeImmutable $requestedAt,
        ?DateTimeImmutable $confirmedAt,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $signup = new self($id, $planId, $clinic, $titular, $terms, $status, $tokenHash, $linkExpiresAt, $requestedAt, $confirmedAt, null, null, null, null, $updatedAt);
        $signup->restoreVersion($version);

        return $signup;
    }

    /**
     * Another e-mail (RN-ASS-021): the earlier link stops working.
     *
     * @throws DomainException SIGNUP_NOT_FOUND
     */
    public function renewLink(string $tokenHash, DateTimeImmutable $now): void
    {
        $this->assertUnconfirmed($now);

        $this->tokenHash = $tokenHash;
        $this->linkExpiresAt = self::linkExpiry($now);
        $this->updatedAt = $now;
    }

    /**
     * The e-mail is confirmed, and the request goes to analysis (RN-ASS-021, RN-ASS-024).
     *
     * @throws DomainException SIGNUP_LINK_INVALID or SIGNUP_LINK_EXPIRED
     */
    public function confirm(string $tokenHash, DateTimeImmutable $now): void
    {
        if ($this->status !== SignupStatus::Unconfirmed || ! hash_equals($this->tokenHash, $tokenHash)) {
            throw self::linkInvalid();
        }

        if ($now >= $this->linkExpiresAt) {
            throw DomainException::businessRule('SIGNUP_LINK_EXPIRED', 'Este link venceu. Peça outro para confirmar o seu e-mail.');
        }

        $this->status = SignupStatus::Pending;
        $this->confirmedAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * @param  Uuid  $accountId  the account born from it
     *
     * @throws DomainException SIGNUP_ALREADY_DECIDED or SIGNUP_EXPIRED
     */
    public function approve(Uuid $accountId, Uuid $operatorId, DateTimeImmutable $now): void
    {
        $this->assertOpenForDecision($now);
        $this->decide(SignupStatus::Approved, $operatorId, $now);
        $this->accountId = $accountId;
    }

    /**
     * @param  string  $reason  internal: the titular gets a standard message (RN-ASS-032)
     *
     * @throws DomainException SIGNUP_ALREADY_DECIDED or SIGNUP_EXPIRED
     */
    public function reject(string $reason, Uuid $operatorId, DateTimeImmutable $now): void
    {
        $this->assertOpenForDecision($now);
        $this->decide(SignupStatus::Rejected, $operatorId, $now);
        $this->rejectionReason = $reason;
    }

    /**
     * Refused without a reason, 30 days after the confirmation (RN-ASS-033).
     *
     * @return bool false when it is not time yet
     */
    public function expire(DateTimeImmutable $now): bool
    {
        if ($this->status !== SignupStatus::Pending || ! $this->isPastDeadline($now)) {
            return false;
        }

        $this->decide(SignupStatus::Expired, null, $now);

        return true;
    }

    public static function linkInvalid(): DomainException
    {
        return DomainException::businessRule('SIGNUP_LINK_INVALID', 'Este link não vale mais: ele já foi usado ou foi trocado por um mais recente.');
    }

    /** RN-ASS-022: generic on purpose, so nobody learns who is a client. */
    public static function notPossible(): DomainException
    {
        return DomainException::conflict('SIGNUP_NOT_POSSIBLE', 'Não foi possível concluir o cadastro. Fale com o suporte do OdontoApp.');
    }

    public static function notFound(): DomainException
    {
        return DomainException::notFound('SIGNUP_NOT_FOUND', 'Cadastro não encontrado.');
    }

    private function assertUnconfirmed(DateTimeImmutable $now): void
    {
        if ($this->status !== SignupStatus::Unconfirmed || $now >= $this->requestedAt->modify('+'.self::UNCONFIRMED_DAYS.' days')) {
            throw self::notFound();
        }
    }

    private function assertOpenForDecision(DateTimeImmutable $now): void
    {
        if ($this->status !== SignupStatus::Pending) {
            throw DomainException::conflict('SIGNUP_ALREADY_DECIDED', 'Este cadastro já foi decidido.');
        }

        if ($this->isPastDeadline($now)) {
            throw DomainException::conflict('SIGNUP_EXPIRED', 'Este cadastro expirou: passou de 30 dias sem decisão. A clínica precisa se cadastrar de novo.');
        }
    }

    private function isPastDeadline(DateTimeImmutable $now): bool
    {
        return $this->confirmedAt === null || $now >= $this->confirmedAt->modify('+'.self::PENDING_DAYS.' days');
    }

    private function decide(SignupStatus $status, ?Uuid $operatorId, DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->decidedAt = $now;
        $this->decidedBy = $operatorId;
        $this->updatedAt = $now;
    }

    private static function linkExpiry(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('+'.self::LINK_HOURS.' hours');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function planId(): Uuid
    {
        return $this->planId;
    }

    public function clinic(): SignupClinic
    {
        return $this->clinic;
    }

    public function titular(): SignupContact
    {
        return $this->titular;
    }

    public function terms(): AcceptedTerms
    {
        return $this->terms;
    }

    public function status(): SignupStatus
    {
        return $this->status;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function linkExpiresAt(): DateTimeImmutable
    {
        return $this->linkExpiresAt;
    }

    public function requestedAt(): DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function decidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function decidedBy(): ?Uuid
    {
        return $this->decidedBy;
    }

    public function rejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function accountId(): ?Uuid
    {
        return $this->accountId;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
