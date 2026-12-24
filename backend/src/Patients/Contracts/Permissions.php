<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts;

/**
 * The permissions Patients owns (PRD-001 §2.3, area Pacientes), as plain data:
 * the central catalog of IdentityAccess turns them into its definitions (ADR-0015 §1),
 * and a Contracts layer uses no other module (ADR-0001). Reading patients has no
 * key: every user of the clinic sees them (catalog of 20 keys).
 */
final class Permissions
{
    public const string PATIENTS_MANAGE = 'patients.manage';

    public const string PATIENTS_DELETE = 'patients.delete';

    /**
     * Key, area shown on screen and description, in the order of the screen.
     *
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::PATIENTS_MANAGE, 'area' => 'Pacientes', 'description' => 'Cadastrar e editar pacientes'],
            ['key' => self::PATIENTS_DELETE, 'area' => 'Pacientes', 'description' => 'Excluir pacientes'],
        ];
    }
}
