<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

/**
 * The text of a certificate, never typed by hand (RN-PRO-043, D-085):
 * "Atesto, para fins {finalidade}, que {paciente} esteve em meu consultório
 * em {data}[, das {início} às {fim}], para tratamento odontológico.
 * {afastamento}[ CID: {código}.]"
 */
final class CertificateText
{
    public static function of(CertificateTerms $terms, string $patientName): string
    {
        $date = self::date($terms->attendedOn);
        $period = $terms->startTime !== null && $terms->endTime !== null ? ", das {$terms->startTime} às {$terms->endTime}" : '';
        $leave = $terms->leaveDays === 0
            ? "O(a) paciente deverá ficar em repouso no dia {$date}."
            : sprintf('O(a) paciente deverá ficar afastado(a) de suas atividades por %d %s, a partir de %s.', $terms->leaveDays, $terms->leaveDays === 1 ? 'dia' : 'dias', $date);
        $cid = $terms->cid === null ? '' : " CID: {$terms->cid}.";

        return "Atesto, para fins {$terms->purposePhrase()}, que {$patientName} esteve em meu consultório em {$date}{$period}, para tratamento odontológico. {$leave}{$cid}";
    }

    /** "YYYY-MM-DD" as "dd/mm/aaaa". */
    public static function date(string $isoDate): string
    {
        [$year, $month, $day] = explode('-', $isoDate);

        return "{$day}/{$month}/{$year}";
    }
}
