<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Documents;

use OdontoApp\Clinics\Domain\Documents\DocumentSettingsRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The titular chooses the paper of the clinic's documents, A5 or A4
 * (RN-PRO-045, D-085). It applies to every PDF generated from then on,
 * documents issued before included: the paper is not part of the document.
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, as the rest of Dados da clínica (RN-IAM-007, D-085); checked here.')]
final readonly class ChangeDocumentPaperSize
{
    public function __construct(
        private DocumentSettingsRepository $settings,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException CLINIC_DATA_TITULAR_ONLY, or VALIDATION_FAILED with DOCUMENT_PAPER_SIZE_INVALID
     */
    public function handle(Actor $actor, string $paperSize): PaperSize
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('CLINIC_DATA_TITULAR_ONLY', 'Só o titular da conta altera os dados da clínica.');
        }

        $chosen = PaperSize::tryFrom(strtoupper(trim($paperSize)));

        if ($chosen === null) {
            $violations = new Violations;
            $violations->add(new Violation('DOCUMENT_PAPER_SIZE_INVALID', 'Escolha A5 ou A4.', 'paper_size'));
            $violations->throwIfAny();
        }

        /** @var PaperSize $chosen */
        $this->transactions->transactional(function () use ($actor, $chosen): void {
            $this->settings->changePaperSize($actor->clinicId, $chosen, $actor->userId, $this->clock->now());
            $this->audit->record(new AuditEntry('clinics.document_paper_size_changed', 'clinics.clinic', $actor->clinicId, $actor->userId, ['paper_size' => $chosen->value]));
        });

        return $chosen;
    }
}
