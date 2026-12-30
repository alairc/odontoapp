<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain;

/**
 * The time zone most of a state uses, for an account that did not choose one
 * (RN-GER-003). The clinic changes it later on its data (RN-IAM-007).
 */
final class StateTimeZone
{
    /** Null for the states on the default time zone, and for an unknown one. */
    public static function of(string $state): ?string
    {
        return match (strtoupper(trim($state))) {
            'AC' => 'America/Rio_Branco',
            'AL', 'SE' => 'America/Maceio',
            'AM' => 'America/Manaus',
            'AP', 'PA' => 'America/Belem',
            'BA' => 'America/Bahia',
            'CE', 'MA', 'PB', 'PI', 'RN' => 'America/Fortaleza',
            'MS' => 'America/Campo_Grande',
            'MT' => 'America/Cuiaba',
            'PE' => 'America/Recife',
            'RO' => 'America/Porto_Velho',
            'RR' => 'America/Boa_Vista',
            'TO' => 'America/Araguaina',
            default => null,
        };
    }
}
