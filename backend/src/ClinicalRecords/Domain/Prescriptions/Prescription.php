<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Prescriptions;

use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\Documents\IssuedData;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A prescription for a patient (RN-PRO-041, RN-PRO-042, RN-PRO-046, D-085):
 * 1 to 30 items, each copied from a template or written by hand, and an
 * optional general guidance. It is a document of its own, apart from the
 * certificate.
 *
 * A draft is created, changed and removed (logically, without a reason) by any
 * user with clinical.documents. Only the Professional of the prescription
 * issues it, with a CRO/UF; then it keeps what it prints (RN-PRO-049) and
 * never changes again: to fix it, it is annulled, with a reason, by that
 * Professional or the titular, and another one is issued.
 */
final class Prescription extends AggregateRoot
{
    public const int MAX_ITEMS = 30;

    /**
     * @param  list<PrescriptionItem>  $items
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private Uuid $professionalId,
        private array $items,
        private ?PrescriptionText $guidance,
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
     * A new draft, for the Professional chosen (RN-PRO-046).
     *
     * @param  list<PrescriptionItem>  $items
     *
     * @throws DomainException PRESCRIPTION_ITEMS_REQUIRED or PRESCRIPTION_ITEMS_LIMIT
     */
    public static function draft(Uuid $id, Uuid $clinicId, Uuid $patientId, Uuid $professionalId, array $items, ?PrescriptionText $guidance, Uuid $by, DateTimeImmutable $at): self
    {
        return new self($id, $clinicId, $patientId, $professionalId, self::checkItems($items), $guidance, $by, $at, $by, $at, null, null, null, null, null, null, null);
    }

    /**
     * @param  list<PrescriptionItem>  $items
     */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        Uuid $professionalId,
        array $items,
        ?PrescriptionText $guidance,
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
        $prescription = new self($id, $clinicId, $patientId, $professionalId, $items, $guidance, $createdBy, $createdAt, $updatedBy, $updatedAt, $issuedAt, $issued, $annulledBy, $annulledAt, $annulReason, $removedBy, $removedAt);
        $prescription->restoreVersion($version);

        return $prescription;
    }

    /**
     * The items of a prescription: at least 1, at most MAX_ITEMS (RN-PRO-042).
     *
     * @param  list<PrescriptionItem>  $items
     * @return list<PrescriptionItem>
     *
     * @throws DomainException PRESCRIPTION_ITEMS_REQUIRED or PRESCRIPTION_ITEMS_LIMIT
     */
    public static function checkItems(array $items): array
    {
        self::checkCount(count($items));

        return $items;
    }

    /**
     * @throws DomainException PRESCRIPTION_ITEMS_REQUIRED or PRESCRIPTION_ITEMS_LIMIT
     */
    public static function checkCount(int $count): void
    {
        if ($count === 0) {
            throw self::itemsViolation('PRESCRIPTION_ITEMS_REQUIRED', 'Inclua pelo menos um item na receita.');
        }

        if ($count > self::MAX_ITEMS) {
            throw self::itemsViolation('PRESCRIPTION_ITEMS_LIMIT', 'Uma receita pode ter no máximo 30 itens.');
        }
    }

    /**
     * Changes a draft freely (RN-PRO-046).
     *
     * @param  list<PrescriptionItem>  $items
     *
     * @throws DomainException VERSION_CONFLICT, PRESCRIPTION_NOT_DRAFT, PRESCRIPTION_ITEMS_REQUIRED or PRESCRIPTION_ITEMS_LIMIT
     */
    public function change(int $seenVersion, Uuid $professionalId, array $items, ?PrescriptionText $guidance, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();

        $this->items = self::checkItems($items);
        $this->professionalId = $professionalId;
        $this->guidance = $guidance;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }

    /**
     * Removes a draft, without a reason (RN-PRO-046). An issued prescription is annulled instead.
     *
     * @throws DomainException VERSION_CONFLICT or PRESCRIPTION_NOT_DRAFT
     */
    public function remove(int $seenVersion, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();

        $this->removedBy = $by;
        $this->removedAt = $at;
    }

    /**
     * Issues the draft: only its Professional does it, and the prescription
     * keeps what it prints (RN-PRO-046, RN-PRO-049).
     *
     * @throws DomainException VERSION_CONFLICT, PRESCRIPTION_ISSUE_NOT_ALLOWED (403) or PRESCRIPTION_NOT_DRAFT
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
     * Annuls an issued prescription with a reason, by its Professional or the
     * titular (RN-PRO-046). It stays in the record as annulled and does not print.
     *
     * @throws DomainException VERSION_CONFLICT, PRESCRIPTION_ANNUL_NOT_ALLOWED (403), PRESCRIPTION_NOT_ISSUED or PRESCRIPTION_ANNULLED
     */
    public function annul(int $seenVersion, Uuid $by, bool $byTitular, ChangeReason $reason, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);

        if (! $byTitular && ! $by->equals($this->professionalId)) {
            throw DomainException::notAllowed('PRESCRIPTION_ANNUL_NOT_ALLOWED', 'Só o profissional da receita ou o titular da conta pode anular.');
        }

        if ($this->isAnnulled()) {
            throw DomainException::businessRule('PRESCRIPTION_ANNULLED', 'Esta receita já foi anulada.');
        }

        if (! $this->isIssued()) {
            throw DomainException::businessRule('PRESCRIPTION_NOT_ISSUED', 'A receita ainda é rascunho: exclua-a.');
        }

        $this->annulledBy = $by;
        $this->annulledAt = $at;
        $this->annulReason = $reason;
    }

    /**
     * Only an issued prescription that was not annulled prints (RN-PRO-046);
     * a draft has only the preview on the screen.
     *
     * @throws DomainException PRESCRIPTION_ANNULLED or PRESCRIPTION_NOT_ISSUED
     */
    public function assertPrintable(): void
    {
        if ($this->isAnnulled()) {
            throw DomainException::businessRule('PRESCRIPTION_ANNULLED', 'Esta receita foi anulada e não se imprime.');
        }

        if (! $this->isIssued()) {
            throw DomainException::businessRule('PRESCRIPTION_NOT_ISSUED', 'A receita ainda é rascunho: emita-a para imprimir.');
        }
    }

    public static function issueNotAllowed(): DomainException
    {
        return DomainException::notAllowed('PRESCRIPTION_ISSUE_NOT_ALLOWED', 'Só o profissional da receita pode emiti-la.');
    }

    /**
     * The items of one use, in the order typed: each use prints in its own
     * section (RN-PRO-042, CA-PRO-004).
     *
     * @return list<PrescriptionItem>
     */
    public function itemsOf(PrescriptionUse $use): array
    {
        return array_values(array_filter($this->items, static fn (PrescriptionItem $item): bool => $item->use === $use));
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

    /** @return list<PrescriptionItem> in the order typed */
    public function items(): array
    {
        return $this->items;
    }

    public function guidance(): ?PrescriptionText
    {
        return $this->guidance;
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

    private static function itemsViolation(string $code, string $message): DomainException
    {
        return DomainException::businessRule($code, $message, new Violation($code, $message, 'items'));
    }

    /**
     * @throws DomainException PRESCRIPTION_NOT_DRAFT
     */
    private function assertDraft(): void
    {
        if (! $this->isDraft()) {
            throw DomainException::businessRule('PRESCRIPTION_NOT_DRAFT', 'Receita emitida não se altera: anule-a e emita outra.');
        }
    }
}
