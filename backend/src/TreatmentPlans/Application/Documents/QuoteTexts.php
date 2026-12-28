<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Documents;

use OdontoApp\TreatmentPlans\Domain\Plans\Face;
use OdontoApp\TreatmentPlans\Domain\Plans\Region;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;

/** How the PDF of a plan writes the tooth or region of an item and a discount in % (RN-PLA-013, RN-PLA-012). */
final class QuoteTexts
{
    /** "Dente 26 · face O/I", "Dentes 26, 27 · faces M, O/I", "Arcada superior" or "—". */
    public static function place(ToothSelection $place): string
    {
        if ($place->region !== null) {
            return self::region($place->region);
        }

        if ($place->teeth === []) {
            return '—';
        }

        $text = (count($place->teeth) === 1 ? 'Dente ' : 'Dentes ').implode(', ', $place->teeth);

        if ($place->faces !== []) {
            $text .= (count($place->faces) === 1 ? ' · face ' : ' · faces ').implode(', ', array_map(self::face(...), $place->faces));
        }

        return $text;
    }

    /** Hundredths of a percent as "10%" or "12,5%". */
    public static function percent(int $hundredths): string
    {
        $whole = intdiv($hundredths, 100);
        $fraction = rtrim(str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT), '0');

        return $fraction === '' ? "{$whole}%" : "{$whole},{$fraction}%";
    }

    private static function region(Region $region): string
    {
        return match ($region) {
            Region::UpperArch => 'Arcada superior',
            Region::LowerArch => 'Arcada inferior',
            Region::WholeMouth => 'Boca toda',
            default => 'Sextante '.substr($region->value, -1),
        };
    }

    private static function face(Face $face): string
    {
        return match ($face) {
            Face::Occlusal => 'O/I',
            Face::Lingual => 'L/P',
            default => $face->value,
        };
    }
}
