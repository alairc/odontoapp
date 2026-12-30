<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain;

/**
 * The time zone most of a state uses, for an account that did not choose one
 * (RN-GER-003). The clinic changes it later on its data (RN-IAM-007).
 */
final class StateTimeZone
{
    private const array ZONES = [
        'AC' => 'America/Rio_Branco',
        'AL' => 'America/Maceio',
        'AM' => 'America/Manaus',
        'AP' => 'America/Belem',
        'BA' => 'America/Bahia',
        'CE' => 'America/Fortaleza',
        'MA' => 'America/Fortaleza',
        'MS' => 'America/Campo_Grande',
        'MT' => 'America/Cuiaba',
        'PA' => 'America/Belem',
        'PB' => 'America/Fortaleza',
        'PE' => 'America/Recife',
        'PI' => 'America/Fortaleza',
        'RN' => 'America/Fortaleza',
        'RO' => 'America/Porto_Velho',
        'RR' => 'America/Boa_Vista',
        'SE' => 'America/Maceio',
        'TO' => 'America/Araguaina',
    ];

    /** Null for the states on the default time zone, and for an unknown one. */
    public static function of(string $state): ?string
    {
        return self::ZONES[strtoupper(trim($state))] ?? null;
    }
}
