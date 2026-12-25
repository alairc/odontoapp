<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\Documents\IssuedData;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A certificate of attendance for a patient (RN-PRO-041, RN-PRO-043,
 * RN-PRO-046, D-085), a document of its own and not a prescription template.
 *
 * A draft is created, changed and removed (logically, without a reason) by any
 * user with clinical.documents. Only the Professional of the certificate
 * issues it, with a CRO/UF, and then it keeps what it prints (RN-PRO-049) and
 * never changes again: to fix it, it is annulled, with a reason, by that
 * Professional or the titular, and another one is issued.
 */
final class Certificate extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private Uuid $professionalId,
        private CertificateTerms $terms,
        private ?CidConsent $cidConsent,
        private readonly Uuid $createdBy,
        private readonly DateTimeImmutable $createdAt,
        private Uuid $updatedBy,
        private DateTimeImmutable $updatedAt,
        private ?DateTimeImmutable $issuedAt,
        private ?IssuedData $issued,
        private ?Uuid $annulledBy,
        private ?DateTimeImmutable $annulledAt,
        private ?ChangeReason $annulReason,
        private ?Uuid $removedBy,
        private ?DateTimeImmutable $removedAt,
    ) {}

    /**
     * A new draft, for the Professional chosen (RN-PRO-046). With an ICD code,
     * the patient's consent must be marked (RN-PRO-043).
     *
     * @throws DomainException CERTIFICATE_CID_CONSENT_REQUIRED
     */
    public static function draft(Uuid $id, Uuid $clinicId, Uuid $patientId, Uuid $professionalId, CertificateTerms $terms, bool $cidConsent, Uuid $by, DateTimeImmutable $at): self
    {
        return new self($id, $clinicId, $patientId, $professionalId, $terms, self::consent($terms, $cidConsent, null, null, $by, $at), $by, $at, $by, $at, null, null, null, null, null, null, null);
    }

    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        Uuid $professionalId,
        CertificateTerms $terms,
        ?CidConsent $cidConsent,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
        Uuid $updatedBy,
        DateTimeImmutable $updatedAt,
        ?DateTimeImmutable $issuedAt,
        ?IssuedData $issued,
        ?Uuid $annulledBy,
        ?DateTimeImmutable $annulledAt,
        ?ChangeReason $annulReason,
        ?Uuid $removedBy,
        ?DateTimeImmutable $removedAt,
        int $version,
    ): self {
        $certificate = new self($id, $clinicId, $patientId, $professionalId, $terms, $cidConsent, $createdBy, $createdAt, $updatedBy, $updatedAt, $issuedAt, $issued, $annulledBy, $annulledAt, $annulReason, $removedBy, $removedAt);
        $certificate->restoreVersion($version);

        return $certificate;
    }

    /**
     * Changes a draft freely (RN-PRO-046). The consent to the ICD code keeps
     * who marked it first while the code stays the same.
     *
     * @throws DomainException VERSION_CONFLICT, CERTIFICATE_NOT_DRAFT or CERTIFICATE_CID_CONSENT_REQUIRED
     */
    public function change(int $seenVersion, Uuid $professionalId, CertificateTerms $terms, bool $cidConsent, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();

        $this->cidConsent = self::consent($terms, $cidConsent, $this->terms->cid, $this->cidConsent, $by, $at);
        $this->professionalId = $professionalId;
        $this->terms = $terms;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }

    /**
     * Removes a draft, without a reason (RN-PRO-046). An issued certificate is annulled instead.
     *
     * @throws DomainException VERSION_CONFLICT or CERTIFICATE_NOT_DRAFT
     */
    public function remove(int $seenVersion, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();

        $this->removedBy = $by;
        $this->removedAt = $at;
    }

    /**
     * Issues the draft: only its Professional does it, and the certificate
     * keeps what it prints (RN-PRO-046, RN-PRO-049).
     *
     * @throws DomainException VERSION_CONFLICT, CERTIFICATE_ISSUE_NOT_ALLOWED (403) or CERTIFICATE_NOT_DRAFT
     */
    public function issue(int $seenVersion, Uuid $by, IssuedData $data, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);

        if (! $by->equals($this->professionalId)) {
            throw self::issueNotAllowed();
        }

        $this->assertDraft();

        $this->issued = $data;
        $this->issuedAt = $at;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }

    /**
     * Annuls an issued certificate with a reason, by its Professional or the
     * titular (RN-PRO-046). It stays in the record as annulled and does not print.
     *
     * @throws DomainException VERSION_CONFLICT, CERTIFICATE_ANNUL_NOT_ALLOWED (403), CERTIFICATE_NOT_ISSUED or CERTIFICATE_ANNULLED
     */
    public function annul(int $seenVersion, Uuid $by, bool $byTitular, ChangeReason $reason, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);

        if (! $byTitular && ! $by->equals($this->professionalId)) {
            throw DomainException::notAllowed('CERTIFICATE_ANNUL_NOT_ALLOWED', 'Só o profissional do atestado ou o titular da conta pode anular.');
        }

        if ($this->isAnnulled()) {
            throw DomainException::businessRule('CERTIFICATE_ANNULLED', 'Este atestado já foi anulado.');
        }

        if (! $this->isIssued()) {
            throw DomainException::businessRule('CERTIFICATE_NOT_ISSUED', 'O atestado ainda é rascunho: exclua-o.');
        }

        $this->annulledBy = $by;
        $this->annulledAt = $at;
        $this->annulReason = $reason;
    }

    /**
     * Only an issued certificate that was not annulled prints (RN-PRO-046);
     * a draft has only the preview on the screen.
     *
     * @throws DomainException CERTIFICATE_ANNULLED or CERTIFICATE_NOT_ISSUED
     */
    public function assertPrintable(): void
    {
        if ($this->isAnnulled()) {
            throw DomainException::businessRule('CERTIFICATE_ANNULLED', 'Este atestado foi anulado e não se imprime.');
        }

        if (! $this->isIssued()) {
            throw DomainException::businessRule('CERTIFICATE_NOT_ISSUED', 'O atestado ainda é rascunho: emita-o para imprimir.');
        }
    }

    public static function issueNotAllowed(): DomainException
    {
        return DomainException::notAllowed('CERTIFICATE_ISSUE_NOT_ALLOWED', 'Só o profissional do atestado pode emiti-lo.');
    }

    /** The text it prints: with the name kept when issued, or the current one in a draft. */
    public function text(string $currentPatientName): string
    {
        return CertificateText::of($this->terms, $this->issued->patientName ?? $currentPatientName);
    }

    public function isDraft(): bool
    {
        return $this->issuedAt === null;
    }

    public function isIssued(): bool
    {
        return $this->issuedAt !== null;
    }

    public function isAnnulled(): bool
    {
        return $this->annulledAt !== null;
    }

    public function isRemoved(): bool
    {
        return $this->removedAt !== null;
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

    public function professionalId(): Uuid
    {
        return $this->professionalId;
    }

    public function terms(): CertificateTerms
    {
        return $this->terms;
    }

    public function cidConsent(): ?CidConsent
    {
        return $this->cidConsent;
    }

    public function createdBy(): Uuid
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedBy(): Uuid
    {
        return $this->updatedBy;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function issuedAt(): ?DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function issued(): ?IssuedData
    {
        return $this->issued;
    }

    public function annulledBy(): ?Uuid
    {
        return $this->annulledBy;
    }

    public function annulledAt(): ?DateTimeImmutable
    {
        return $this->annulledAt;
    }

    public function annulReason(): ?ChangeReason
    {
        return $this->annulReason;
    }

    public function removedBy(): ?Uuid
    {
        return $this->removedBy;
    }

    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }

    /**
     * The consent to the ICD code: none without a code; required with one;
     * kept from before while the code stays the same.
     *
     * @throws DomainException CERTIFICATE_CID_CONSENT_REQUIRED
     */
    private static function consent(CertificateTerms $terms, bool $given, ?string $previousCid, ?CidConsent $previous, Uuid $by, DateTimeImmutable $at): ?CidConsent
    {
        if ($terms->cid === null) {
            return null;
        }

        if (! $given) {
            throw self::consentRequired();
        }

        return $previous !== null && $previousCid === $terms->cid ? $previous : new CidConsent($by, $at);
    }

    public static function consentRequired(): DomainException
    {
        $violation = new Violation('CERTIFICATE_CID_CONSENT_REQUIRED', 'Marque que o paciente autorizou a inclusão do CID.', 'cid_consent');

        return DomainException::businessRule($violation->code, $violation->message, $violation);
    }

    /**
     * @throws DomainException CERTIFICATE_NOT_DRAFT
     */
    private function assertDraft(): void
    {
        if (! $this->isDraft()) {
            throw DomainException::businessRule('CERTIFICATE_NOT_DRAFT', 'Atestado emitido não se altera: anule-o e emita outro.');
        }
    }
}
