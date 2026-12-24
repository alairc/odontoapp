<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

mutates(StorageKey::class);

const KEY_CLINIC = '01940000-0000-7000-8000-000000000001';
const KEY_OBJECT = '01940000-0000-7000-8000-0000000000aa';

test('ADR-0007: the object key starts with the clinic, then the area, then the object id', function (): void {
    $key = new StorageKey(new Uuid(KEY_CLINIC), 'clinical-records/exam-files', new Uuid(KEY_OBJECT));

    expect($key->value)->toBe(KEY_CLINIC.'/clinical-records/exam-files/'.KEY_OBJECT)
        ->and((string) $key)->toBe($key->value);
});

test('ADR-0007: the area is made of lowercase words, never a file name or a path escape', function (string $area): void {
    new StorageKey(new Uuid(KEY_CLINIC), $area, new Uuid(KEY_OBJECT));
})->throws(InvalidArgumentException::class)->with([
    'empty' => '',
    'file name' => 'exame.pdf',
    'parent dir' => '../other',
    'leading slash' => '/clinics',
    'trailing slash' => 'clinics/',
    'double slash' => 'clinics//logo',
    'upper case' => 'Clinics',
    'starts with digit' => '1clinics',
    'space' => 'clinic logo',
    'line break' => "clinics\n",
]);
