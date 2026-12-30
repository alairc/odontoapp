<?php

declare(strict_types=1);

use OdontoApp\Clinics\Domain\StateTimeZone;

mutates(StateTimeZone::class);

test('RN-GER-003: the state of the clinic gives its time zone; the others stay on the default one', function (string $state, ?string $zone): void {
    expect(StateTimeZone::of($state))->toBe($zone);
})->with([
    ['AC', 'America/Rio_Branco'], ['AL', 'America/Maceio'], ['AM', 'America/Manaus'], ['AP', 'America/Belem'], ['BA', 'America/Bahia'],
    ['CE', 'America/Fortaleza'], ['MA', 'America/Fortaleza'], ['MS', 'America/Campo_Grande'], ['MT', 'America/Cuiaba'], ['PA', 'America/Belem'],
    ['PB', 'America/Fortaleza'], ['PE', 'America/Recife'], ['PI', 'America/Fortaleza'], ['RN', 'America/Fortaleza'], ['RO', 'America/Porto_Velho'],
    ['RR', 'America/Boa_Vista'], ['SE', 'America/Maceio'], ['TO', 'America/Araguaina'],
    [' am ', 'America/Manaus'], ['SP', null], ['DF', null], ['', null],
]);
