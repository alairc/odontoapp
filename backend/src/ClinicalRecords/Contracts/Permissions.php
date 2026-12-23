<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Contracts;

/**
 * The permissions ClinicalRecords owns (PRD-001 §2.3, area Prontuário), as
 * plain data, like Patients\Contracts\Permissions (T-140). They left
 * IdentityAccess's planned list with the same keys and texts (T-079).
 */
final class Permissions
{
    public const string CLINICAL_VIEW = 'clinical.view';

    public const string CLINICAL_WRITE = 'clinical.write';

    public const string CLINICAL_DOCUMENTS = 'clinical.documents';

    /**
     * Key, area shown on screen and description, in the order of the screen.
     *
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::CLINICAL_VIEW, 'area' => 'Prontuário', 'description' => 'Ver evoluções, anamnese, exames, receitas e atestados'],
            ['key' => self::CLINICAL_WRITE, 'area' => 'Prontuário', 'description' => 'Registrar e corrigir evoluções, anamnese e exames'],
            ['key' => self::CLINICAL_DOCUMENTS, 'area' => 'Prontuário', 'description' => 'Emitir receitas e atestados (também exige ser Profissional com CRO)'],
        ];
    }
}
