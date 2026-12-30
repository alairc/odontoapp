<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use DateTimeImmutable;
use OdontoApp\Catalog\Contracts\Permissions as CatalogPermissions;
use OdontoApp\ClinicalRecords\Contracts\Permissions as ClinicalRecordsPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\Patients\Contracts\Permissions as PatientsPermissions;
use OdontoApp\Receivables\Contracts\Permissions as ReceivablesPermissions;
use OdontoApp\Reporting\Contracts\Permissions as ReportingPermissions;
use OdontoApp\Scheduling\Contracts\Permissions as SchedulingPermissions;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions as TreatmentPlansPermissions;

/** Users of one fictitious clinic, built in memory for the rules of the domain. */
final class Members
{
    public const string CLINIC = '01936a00-0000-7000-8000-0000000000c1';

    /** The v1 catalog as the service provider declares it. */
    public static function catalog(): PermissionCatalog
    {
        $catalog = new PermissionCatalog;
        $catalog->declare(...PermissionDefinition::fromModule(PatientsPermissions::definitions()), ...PermissionDefinition::fromModule(SchedulingPermissions::definitions()), ...PermissionDefinition::fromModule(ClinicalRecordsPermissions::definitions()), ...PermissionDefinition::fromModule(TreatmentPlansPermissions::definitions()), ...PermissionDefinition::fromModule(ReceivablesPermissions::definitions()), ...PermissionDefinition::fromModule(ReportingPermissions::definitions()), ...PermissionDefinition::fromModule(CatalogPermissions::definitions()), ...Permissions::definitions());

        return $catalog;
    }

    public static function titular(string $suffix = '001'): User
    {
        return self::user($suffix, 'professional', true);
    }

    public static function professional(string $suffix = '002'): User
    {
        return self::user($suffix, 'professional', false);
    }

    public static function collaborator(string $suffix = '003'): User
    {
        return self::user($suffix, 'collaborator', false);
    }

    public static function actor(User $user): Actor
    {
        return new Actor($user->id(), $user->clinicId(), $user->profile()->kind->value === 'professional', $user->isTitular());
    }

    private static function user(string $suffix, string $kind, bool $titular): User
    {
        $at = new DateTimeImmutable('2026-12-12 12:00:00');

        return User::restore(
            new Uuid("01936a00-0000-7000-8000-000000000{$suffix}"),
            new Uuid(self::CLINIC),
            new Email("pessoa{$suffix}@sorriso.example"),
            MemberProfile::fromInput('Pessoa Fictícia', $kind, $kind === 'professional' ? 'green' : null),
            $titular,
            new PasswordHash('$argon2id$x'),
            $at,
            $at,
            $at,
            1,
        );
    }
}
