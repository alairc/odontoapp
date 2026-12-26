<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/**
 * A tooth face (RN-PLA-013): mesial, distal, occlusal or incisal (one face,
 * "O/I"), vestibular, lingual or palatal (one face, "L/P"). I and P are read
 * as O and L (T-270).
 */
enum Face: string
{
    case Mesial = 'M';
    case Distal = 'D';
    case Occlusal = 'O';
    case Vestibular = 'V';
    case Lingual = 'L';

    public static function fromInput(string $code): ?self
    {
        return match (strtoupper(trim($code))) {
            'I' => self::Occlusal,
            'P' => self::Lingual,
            default => self::tryFrom(strtoupper(trim($code))),
        };
    }
}
