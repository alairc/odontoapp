<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Document\DocumentText;

/* How a printed document writes dates and money (RN-FIN-016, RN-PLA-022). */

mutates(DocumentText::class);

test('RN-FIN-016: money prints as "R$ 1.234,56", with the thousands and two decimals', function (int $cents, string $text): void {
    expect(DocumentText::brl($cents))->toBe($text);
})->with([
    [0, 'R$ 0,00'],
    [5, 'R$ 0,05'],
    [10050, 'R$ 100,50'],
    [123456789, 'R$ 1.234.567,89'],
    [-4000, '-R$ 40,00'],
    [-1, '-R$ 0,01'],
]);

test('RN-FIN-016: a date prints as dd/mm/aaaa', function (): void {
    expect(DocumentText::date('2027-01-05'))->toBe('05/01/2027');
});

test('RN-FIN-016: the amount of a receipt is written in words, in reais and centavos', function (int $cents, string $words): void {
    expect(DocumentText::amountInWords($cents))->toBe($words);
})->with([
    [0, 'zero reais'],
    [1, 'um centavo'],
    [99, 'noventa e nove centavos'],
    [100, 'um real'],
    [101, 'um real e um centavo'],
    [200, 'dois reais'],
    [1000, 'dez reais'],
    [1500, 'quinze reais'],
    [1900, 'dezenove reais'],
    [2000, 'vinte reais'],
    [2100, 'vinte e um reais'],
    [10000, 'cem reais'],
    [10100, 'cento e um reais'],
    [15030, 'cento e cinquenta reais e trinta centavos'],
    [99999, 'novecentos e noventa e nove reais e noventa e nove centavos'],
    [100000, 'mil reais'],
    [100100, 'mil e um reais'],
    [109900, 'mil e noventa e nove reais'],
    [110000, 'mil e cem reais'],
    [115000, 'mil cento e cinquenta reais'],
    [120000, 'mil e duzentos reais'],
    [234500, 'dois mil trezentos e quarenta e cinco reais'],
    [1000000, 'dez mil reais'],
    [10000000, 'cem mil reais'],
    [12345600, 'cento e vinte e três mil quatrocentos e cinquenta e seis reais'],
    [100000000, 'um milhão de reais'],
    [150000000, 'um milhão e quinhentos mil reais'],
    [200000000, 'dois milhões de reais'],
    [100000100, 'um milhão e um reais'],
    [100100000, 'um milhão e mil reais'],
    [100000000000, 'um bilhão de reais'],
    [99999999999999, 'novecentos e noventa e nove bilhões novecentos e noventa e nove milhões novecentos e noventa e nove mil novecentos e noventa e nove reais e noventa e nove centavos'],
]);

test('RN-FIN-016: a negative amount, or one of a trillion reais or more, has no words', function (int $cents): void {
    expect(fn () => DocumentText::amountInWords($cents))->toThrow(InvalidArgumentException::class);
})->with([-1, 100_000_000_000_000]);
