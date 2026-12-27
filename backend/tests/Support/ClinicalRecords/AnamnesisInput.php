<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkToken;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Anamnesis versions stored straight through the repository, for fixtures (fictitious answers). */
final class AnamnesisInput
{
    /** A version filled at the clinic by the user. */
    public static function atClinic(Uuid $clinicId, Uuid $patientId, Uuid $by): Uuid
    {
        $clock = app(Clock::class);

        return self::store($clinicId, Anamnesis::fillAtClinic(Uuid::generate($clock), $clinicId, $patientId, Questionnaire::current()->answers(['smoker' => 'no']), $by, true, $clock->now()));
    }

    /** A version filled by the patient, not reviewed yet (RN-PRO-014). */
    public static function byPatient(Uuid $clinicId, Uuid $patientId): Uuid
    {
        $clock = app(Clock::class);

        return self::store($clinicId, Anamnesis::fillByPatient(Uuid::generate($clock), $clinicId, $patientId, Questionnaire::current()->answers(['allergy' => 'yes', 'allergy_detail' => 'Dipirona']), true, $clock->now()));
    }

    /** An open link of the patient, of 72 hours (RN-PRO-016). */
    public static function link(Uuid $clinicId, Uuid $patientId, Uuid $by): Uuid
    {
        $clock = app(Clock::class);
        $link = AnamnesisLink::issue(Uuid::generate($clock), $clinicId, $patientId, AnamnesisLinkToken::generate(), $by, $clock->now(), $clock->now()->modify('+72 hours'));
        InTenant::run($clinicId, static fn () => app(AnamnesisLinkRepository::class)->save($link));

        return $link->id();
    }

    private static function store(Uuid $clinicId, Anamnesis $anamnesis): Uuid
    {
        InTenant::run($clinicId, static fn () => app(AnamnesisRepository::class)->save($anamnesis));

        return $anamnesis->id();
    }
}
