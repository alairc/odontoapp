<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Document;

use InvalidArgumentException;

/**
 * How a printed document writes dates and money in pt-BR: "dd/mm/aaaa",
 * "R$ 1.234,56" and the amount in words of a receipt (RN-FIN-016).
 */
final class DocumentText
{
    private const array UNITS = ['', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze', 'treze', 'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];

    private const array TENS = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];

    private const array HUNDREDS = ['', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos', 'seiscentos', 'setecentos', 'oitocentos', 'novecentos'];

    /** Groups of three digits above the units: [singular, plural]. */
    private const array SCALES = [['', ''], ['mil', 'mil'], ['milhão', 'milhões'], ['bilhão', 'bilhões']];

    /** "Y-m-d" as "dd/mm/aaaa". */
    public static function date(string $isoDate): string
    {
        [$year, $month, $day] = explode('-', $isoDate);

        return "{$day}/{$month}/{$year}";
    }

    /** "R$ 1.234,56"; a negative value starts with "-R$". */
    public static function brl(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.'R$ '.number_format(intdiv($cents, 100), 0, ',', '.').','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * "cento e cinquenta reais e trinta centavos", "um real", "um milhão de reais".
     *
     * @throws InvalidArgumentException for a negative value or one of a trillion reais or more
     */
    public static function amountInWords(int $cents): string
    {
        if ($cents < 0 || $cents >= 100_000_000_000_000) {
            throw new InvalidArgumentException('The amount must be between zero and a trillion reais.');
        }

        $reais = intdiv($cents, 100);
        $centavos = $cents % 100;

        if ($reais === 0 && $centavos === 0) {
            return 'zero reais';
        }

        $parts = [];

        if ($reais > 0) {
            $currency = $reais === 1 ? 'real' : 'reais';
            $parts[] = self::number($reais).($reais % 1_000_000 === 0 ? ' de ' : ' ').$currency;
        }

        if ($centavos > 0) {
            $parts[] = self::number($centavos).' '.($centavos === 1 ? 'centavo' : 'centavos');
        }

        return implode(' e ', $parts);
    }

    /** A positive whole number in words, masculine. */
    private static function number(int $value): string
    {
        $groups = [];

        for ($scale = 0; $value > 0; $scale++) {
            $groups[$scale] = $value % 1000;
            $value = intdiv($value, 1000);
        }

        $words = [];

        foreach (array_reverse($groups, true) as $scale => $group) {
            if ($group === 0) {
                continue;
            }

            $words[] = ['group' => $group, 'text' => match (true) {
                $scale === 0 => self::hundreds($group),
                $scale === 1 => $group === 1 ? 'mil' : self::hundreds($group).' mil',
                default => self::hundreds($group).' '.self::SCALES[$scale][$group === 1 ? 0 : 1],
            }];
        }

        $text = $words[0]['text'];

        foreach (array_slice($words, 1, null, true) as $n => $word) {
            $last = $n === array_key_last($words);
            $text .= $last && ($word['group'] < 100 || $word['group'] % 100 === 0) ? ' e '.$word['text'] : ' '.$word['text'];
        }

        return $text;
    }

    /** 1 to 999 in words. */
    private static function hundreds(int $value): string
    {
        if ($value === 100) {
            return 'cem';
        }

        $words = [];
        $hundred = intdiv($value, 100);
        $rest = $value % 100;

        if ($hundred > 0) {
            $words[] = self::HUNDREDS[$hundred];
        }

        if ($rest > 0 && $rest < 20) {
            $words[] = self::UNITS[$rest];
        } elseif ($rest >= 20) {
            $words[] = self::TENS[intdiv($rest, 10)].($rest % 10 === 0 ? '' : ' e '.self::UNITS[$rest % 10]);
        }

        return implode(' e ', $words);
    }
}
