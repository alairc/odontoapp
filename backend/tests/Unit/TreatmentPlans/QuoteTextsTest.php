<?php

declare(strict_types=1);

use OdontoApp\TreatmentPlans\Application\Documents\QuoteTexts;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;

/* How the PDF of a plan writes the tooth or region of an item and a discount in % (RN-PLA-022). */

mutates(QuoteTexts::class);

test('RN-PLA-022: an item prints its teeth with the faces, or its region by name, or a dash', function (array $teeth, ?string $region, array $faces, string $text): void {
    expect(QuoteTexts::place(ToothSelection::of($teeth, $region, $faces)))->toBe($text);
})->with([
    [[], null, [], '—'],
    [[26], null, [], 'Dente 26'],
    [[26], null, ['O'], 'Dente 26 · face O/I'],
    [[27, 26], null, ['L', 'M', 'D', 'V'], 'Dentes 26, 27 · faces M, D, V, L/P'],
    [[], 'upper_arch', [], 'Arcada superior'],
    [[], 'lower_arch', [], 'Arcada inferior'],
    [[], 'sextant_1', [], 'Sextante 1'],
    [[], 'sextant_6', [], 'Sextante 6'],
    [[], 'whole_mouth', [], 'Boca toda'],
]);

test('RN-PLA-022: a discount in % prints without useless decimals', function (int $hundredths, string $text): void {
    expect(QuoteTexts::percent($hundredths))->toBe($text);
})->with([
    [1000, '10%'],
    [1250, '12,5%'],
    [1205, '12,05%'],
    [5, '0,05%'],
    [10000, '100%'],
]);
