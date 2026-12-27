<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

/**
 * The exam groups a new clinic starts with, without exams (D-082, RN-IAM-004):
 * the legacy's, without its repeated "Digitalizações".
 */
final class DefaultExamGroups
{
    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return ['Radiografias', 'Digitalizações', 'Fotografias', 'Tomografia', 'Cirúrgico'];
    }
}
