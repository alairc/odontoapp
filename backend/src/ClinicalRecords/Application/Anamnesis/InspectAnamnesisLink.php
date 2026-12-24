<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * What the page of an anamnesis link shows (RN-PRO-016): the patient's first
 * name only, the clinic, when the link expires and the questions. Nothing else
 * of the patient comes out.
 *
 * @phpstan-import-type QuestionnaireData from ShowAnamnesisQuestionnaire
 */
#[NoPermissionRequired(reason: 'The patient opens the link without login; the token is the credential (RN-PRO-016).')]
final readonly class InspectAnamnesisLink
{
    public function __construct(
        private AnamnesisLinks $links,
        private Clock $clock,
    ) {}

    /**
     * @return array{first_name: string, clinic_name: string, expires_at: string, questionnaire: QuestionnaireData}
     *
     * @throws DomainException ANAMNESIS_LINK_EXPIRED
     */
    public function handle(#[SensitiveParameter] string $token): array
    {
        return $this->links->open($token, fn (AnamnesisLink $link, string $firstName, string $clinicName): array => [
            'first_name' => $firstName,
            'clinic_name' => $clinicName,
            'expires_at' => $link->expiresAt()->setTimezone($this->clock->timeZone())->format(DateTimeInterface::ATOM),
            'questionnaire' => ShowAnamnesisQuestionnaire::of(Questionnaire::current()),
        ]);
    }
}
