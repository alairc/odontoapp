<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisAnswers;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkToken;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use SensitiveParameter;

/**
 * The patient sends the anamnesis by the link (RN-PRO-017): the answers of the
 * current questionnaire and their own declaration, required (RN-PRO-015). It
 * becomes the current version at once, not reviewed (RN-PRO-014), and the link
 * is used up. Broken answers leave the link open; a second sending, even at
 * the same time, finds it expired (CA-PRO-002).
 */
#[NoPermissionRequired(reason: 'The patient sends the answers without login; the token is the credential (RN-PRO-016).')]
final readonly class SubmitAnamnesisLink
{
    public function __construct(
        private AnamnesisLinks $links,
        private AnamnesisLinkRepository $linkRepository,
        private AnamnesisRepository $anamneses,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  array<mixed>|null  $answers
     * @return array{first_name: string, clinic_name: string}
     *
     * @throws DomainException ANAMNESIS_LINK_EXPIRED or VALIDATION_FAILED with every broken answer
     */
    public function handle(#[SensitiveParameter] string $token, ?array $answers, bool $declared): array
    {
        return $this->links->open($token, function (AnamnesisLink $link, string $firstName, string $clinicName) use ($answers, $declared): array {
            $violations = new Violations;
            $filled = $violations->collect('answers', static fn (): AnamnesisAnswers => Questionnaire::current()->answers($answers ?? []));

            if (! $declared) {
                $violations->add(new Violation('ANAMNESIS_DECLARATION_REQUIRED', 'Marque a declaração de que as informações são verdadeiras.', 'declared'));
            }

            $violations->throwIfAny();

            /** @var AnamnesisAnswers $filled */
            $now = $this->clock->now();
            $anamnesis = Anamnesis::fillByPatient(Uuid::generate($this->clock), $link->clinicId(), $link->patientId(), $filled, $declared, $now);

            try {
                $this->transactions->transactional(function () use ($link, $anamnesis, $now): void {
                    $this->anamneses->save($anamnesis);
                    $link->use($anamnesis->id(), $now);
                    $this->linkRepository->save($link);

                    $this->audit->record(new AuditEntry('clinical.anamnesis_recorded', 'clinical.anamnesis', $anamnesis->id(), null, [
                        'patient_id' => $anamnesis->patientId()->value,
                        'source' => $anamnesis->source()->value,
                        'link_id' => $link->id()->value,
                    ]));
                });
            } catch (DomainException $error) {
                throw $error->kind === ErrorKind::Conflict ? AnamnesisLinkToken::expired() : $error;
            }

            return ['first_name' => $firstName, 'clinic_name' => $clinicName];
        });
    }
}
