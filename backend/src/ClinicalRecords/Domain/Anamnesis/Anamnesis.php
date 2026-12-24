<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One version of a patient's anamnesis (RN-PRO-012): each filling is a new
 * one, never overwritten; the newest is the current. A patient with none is
 * "sem anamnese" (RN-PRO-013).
 *
 * Every version keeps the patient's declaration that the answers are true,
 * with when and by which source (RN-PRO-015). One filled by the patient counts
 * at once, but stays "not reviewed" until a Professional reviews it; the
 * review records who and when and changes no answer (RN-PRO-014). The review
 * is the only change a version accepts.
 */
final class Anamnesis extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private readonly AnamnesisAnswers $answers,
        private readonly AnamnesisSource $source,
        private readonly ?Uuid $filledBy,
        private readonly DateTimeImmutable $filledAt,
        private ?Uuid $reviewedBy,
        private ?DateTimeImmutable $reviewedAt,
    ) {}

    /**
     * Filled at the clinic by a user, who records that the patient declared
     * the answers true (RN-PRO-015).
     *
     * @throws DomainException ANAMNESIS_DECLARATION_REQUIRED
     */
    public static function fillAtClinic(Uuid $id, Uuid $clinicId, Uuid $patientId, AnamnesisAnswers $answers, Uuid $by, bool $declared, DateTimeImmutable $at): self
    {
        self::assertDeclared($declared);

        return new self($id, $clinicId, $patientId, $answers, AnamnesisSource::Clinic, $by, $at, null, null);
    }

    /**
     * Filled by the patient through the link, with their own declaration
     * (RN-PRO-014, RN-PRO-015).
     *
     * @throws DomainException ANAMNESIS_DECLARATION_REQUIRED
     */
    public static function fillByPatient(Uuid $id, Uuid $clinicId, Uuid $patientId, AnamnesisAnswers $answers, bool $declared, DateTimeImmutable $at): self
    {
        self::assertDeclared($declared);

        return new self($id, $clinicId, $patientId, $answers, AnamnesisSource::Patient, null, $at, null, null);
    }

    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        AnamnesisAnswers $answers,
        AnamnesisSource $source,
        ?Uuid $filledBy,
        DateTimeImmutable $filledAt,
        ?Uuid $reviewedBy,
        ?DateTimeImmutable $reviewedAt,
        int $version,
    ): self {
        $anamnesis = new self($id, $clinicId, $patientId, $answers, $source, $filledBy, $filledAt, $reviewedBy, $reviewedAt);
        $anamnesis->restoreVersion($version);

        return $anamnesis;
    }

    /**
     * Confirms a version the patient filled (RN-PRO-014), without changing it.
     *
     * @throws DomainException ANAMNESIS_REVIEW_NOT_NEEDED
     */
    public function review(Uuid $by, DateTimeImmutable $at): void
    {
        if (! $this->needsReview()) {
            throw DomainException::businessRule('ANAMNESIS_REVIEW_NOT_NEEDED', 'Esta versão não precisa de revisão: foi preenchida na clínica ou já foi revisada.');
        }

        $this->reviewedBy = $by;
        $this->reviewedAt = $at;
    }

    public function needsReview(): bool
    {
        return $this->source === AnamnesisSource::Patient && $this->reviewedAt === null;
    }

    /** @return list<string> the risk answers (RN-PRO-011) */
    public function alerts(): array
    {
        return $this->answers->alerts();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function answers(): AnamnesisAnswers
    {
        return $this->answers;
    }

    public function source(): AnamnesisSource
    {
        return $this->source;
    }

    /** The user who filled it at the clinic; null when the patient filled it. */
    public function filledBy(): ?Uuid
    {
        return $this->filledBy;
    }

    /** When it was filled, which is also when the patient's declaration was given (RN-PRO-015). */
    public function filledAt(): DateTimeImmutable
    {
        return $this->filledAt;
    }

    public function reviewedBy(): ?Uuid
    {
        return $this->reviewedBy;
    }

    public function reviewedAt(): ?DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    private static function assertDeclared(bool $declared): void
    {
        if (! $declared) {
            throw DomainException::businessRule('ANAMNESIS_DECLARATION_REQUIRED', 'Marque a declaração de que as informações são verdadeiras.');
        }
    }
}
