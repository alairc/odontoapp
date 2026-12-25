<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Error\DomainException;

mutates(PrescriptionText::class);

function prescriptionTextError(callable $build): string
{
    try {
        $build();
    } catch (DomainException $error) {
        return $error->errorCode.': '.$error->getMessage();
    }

    return 'none';
}

test('RN-PRO-040: the name is trimmed, its spaces collapsed, and counted after that', function (): void {
    expect(PrescriptionText::name("  Amoxicilina \t\n 500 mg  ")->value)->toBe('Amoxicilina 500 mg')
        ->and(PrescriptionText::name('  Gelo.  ')->value)->toBe('Gelo.')
        ->and(prescriptionTextError(static fn () => PrescriptionText::name(" \n ")))->toBe('PRESCRIPTION_TEXT_REQUIRED: Informe o nome.')
        ->and(prescriptionTextError(static fn () => PrescriptionText::name('  Ge   l ')))->toBe('PRESCRIPTION_TEXT_TOO_SHORT: O nome precisa ter pelo menos 5 caracteres.')
        ->and(prescriptionTextError(static fn () => PrescriptionText::name(' '.str_repeat('é', 151).' ')))->toBe('PRESCRIPTION_TEXT_TOO_LONG: O texto pode ter no máximo 150 caracteres.')
        ->and(mb_strlen(PrescriptionText::name(' '.str_repeat('é', 150).' ')->value))->toBe(150);
});

test('RN-PRO-040: a one-line field is trimmed and collapsed, null when blank, and up to 250 characters', function (): void {
    expect(PrescriptionText::optionalLine("  500 \n mg ")?->value)->toBe('500 mg')
        ->and(PrescriptionText::optionalLine(" \t "))->toBeNull()
        ->and(PrescriptionText::optionalLine(null))->toBeNull()
        ->and(mb_strlen((string) PrescriptionText::optionalLine(' '.str_repeat('a', 250).' ')?->value))->toBe(250)
        ->and(prescriptionTextError(static fn () => PrescriptionText::optionalLine(str_repeat('a', 251))))->toBe('PRESCRIPTION_TEXT_TOO_LONG: O texto pode ter no máximo 250 caracteres.');
});

test('RN-PRO-040: a text keeps its line breaks, any of them as \n, trimmed at both ends, null when blank, and up to 1,000 characters', function (): void {
    expect(PrescriptionText::optionalText("  Tomar 1 cápsula.\rPor 7 dias.\r\nCom água.  ")?->value)->toBe("Tomar 1 cápsula.\nPor 7 dias.\nCom água.")
        ->and(PrescriptionText::optionalText(" \r\n "))->toBeNull()
        ->and(PrescriptionText::optionalText(null))->toBeNull()
        ->and(mb_strlen((string) PrescriptionText::optionalText(' '.str_repeat('c', 1000).' ')?->value))->toBe(1000)
        ->and(prescriptionTextError(static fn () => PrescriptionText::optionalText(str_repeat('c', 1001))))->toBe('PRESCRIPTION_TEXT_TOO_LONG: O texto pode ter no máximo 1.000 caracteres.');
});

test('RN-PRO-040: the texts are stored composed, and the key ignores case and accents', function (): void {
    $decomposed = "Ácido mefena\u{0302}mico";

    expect(PrescriptionText::name($decomposed)->value)->toBe('Ácido mefenâmico')
        ->and(PrescriptionText::optionalLine($decomposed)?->value)->toBe('Ácido mefenâmico')
        ->and(PrescriptionText::optionalText($decomposed)?->value)->toBe('Ácido mefenâmico')
        ->and(PrescriptionText::name('ÁCIDO Mefenâmico')->key())->toBe('acido mefenamico')
        ->and(PrescriptionText::name($decomposed)->key())->toBe('acido mefenamico');
});
