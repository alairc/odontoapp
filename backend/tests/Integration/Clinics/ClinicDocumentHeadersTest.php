<?php

declare(strict_types=1);

use OdontoApp\Clinics\Application\Documents\ChangeDocumentPaperSize;
use OdontoApp\Clinics\Application\Documents\CurrentClinicDocumentHeaders;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\Clinics\Contracts\Documents\ClinicIssuer;
use OdontoApp\Clinics\Contracts\Documents\DocumentAddress;
use OdontoApp\Clinics\Contracts\Documents\DocumentImage;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Clinics\LogoInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The header of the documents, read by other modules through the Clinics
 * contract (RN-PRO-044, RN-PRO-045, D-085). The clinic is the one of
 * ClinicInput::company(): commercial address on Avenida Central, 2000.
 */

mutates(CurrentClinicDocumentHeaders::class, DocumentAddress::class, DocumentImage::class, ClinicIssuer::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 10:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->headers = fn (): ClinicDocumentHeaders => app(ClinicDocumentHeaders::class);
});

test('RN-PRO-044: the header carries the trade name, the formatted phone and the commercial address; the paper starts in A5', function (): void {
    $header = InTenant::run($this->clinic, fn () => ($this->headers)()->header($this->clinic));

    expect($header->tradeName)->toBe('Clínica Sorriso')
        ->and($header->commercialPhone)->toBe('(11) 3456-7890')
        ->and($header->address)->toEqual(new DocumentAddress('Avenida Central', '2000', null, 'Jardim Exemplo', 'São Paulo', 'SP', '01310-100'))
        ->and($header->address->line())->toBe('Avenida Central, 2000 - Jardim Exemplo - São Paulo/SP - CEP 01310-100')
        ->and($header->paperSize)->toBe(PaperSize::A5);
});

test('RN-PRO-044: the address line shows the complement when there is one', function (): void {
    $address = new DocumentAddress('Rua das Acácias', '100', 'Sala 2', 'Jardim Exemplo', 'São Paulo', 'SP', '01310-100');

    expect($address->line())->toBe('Rua das Acácias, 100, Sala 2 - Jardim Exemplo - São Paulo/SP - CEP 01310-100');
});

test('RN-PRO-045: the header carries the paper the titular chose', function (): void {
    $actor = IdentityInput::actor($this->clinic, $this->maria);
    InTenant::run($this->clinic, fn () => app(ChangeDocumentPaperSize::class)->handle($actor, 'A4'));

    expect(InTenant::run($this->clinic, fn () => ($this->headers)()->header($this->clinic)->paperSize))->toBe(PaperSize::A4);
});

test('RN-PRO-044: without a logo the document prints none', function (): void {
    expect(InTenant::run($this->clinic, fn () => ($this->headers)()->logo($this->clinic)))->toBeNull();
});

test('RN-PRO-044: the logo comes inline, byte for byte, ready for the HTML of the document (ADR-0008 §3)', function (): void {
    LogoInput::stored($this->clinic, $this->maria);

    $logo = InTenant::run($this->clinic, fn () => ($this->headers)()->logo($this->clinic));

    expect($logo)->toEqual(new DocumentImage('image/png', ExamFileInput::png()))
        ->and($logo->dataUri())->toBe('data:image/png;base64,'.base64_encode(ExamFileInput::png()));
});

test('ADR-0017: a storage that fails while reading the logo is FILE_STORAGE_UNAVAILABLE, not a document without logo', function (): void {
    LogoInput::stored($this->clinic, $this->maria);
    $this->app->instance(FileStorage::class, new class implements FileStorage
    {
        public function put(StorageKey $key, mixed $contents, string $mediaType): void {}

        public function read(StorageKey $key): mixed
        {
            throw DomainException::unavailable('FILE_STORAGE_UNAVAILABLE', 'O armazenamento de arquivos não respondeu.');
        }

        public function delete(StorageKey $key): void {}

        public function exists(StorageKey $key): bool
        {
            return true;
        }
    });

    expect(fn () => InTenant::run($this->clinic, fn () => ($this->headers)()->logo($this->clinic)))
        ->toThrow(DomainException::class, 'O armazenamento de arquivos não respondeu.');
});

test('RN-FIN-016: the receipt names the company that receives, with its legal name and formatted CNPJ', function (): void {
    $issuer = InTenant::run($this->clinic, fn () => ($this->headers)()->issuer($this->clinic));

    expect($issuer)->toEqual(new ClinicIssuer('Clínica Sorriso Exemplo Ltda.', 'CNPJ', '11.222.333/0001-81'))
        ->and($issuer->line())->toBe('Clínica Sorriso Exemplo Ltda. · CNPJ 11.222.333/0001-81');
});

test('RN-FIN-016: an individual contractor receives with the full name and the formatted CPF', function (): void {
    $clinic = ClinicInput::register(ClinicInput::individual(['document' => ClinicInput::CPF]));

    expect(InTenant::run($clinic, fn () => ($this->headers)()->issuer($clinic)))
        ->toEqual(new ClinicIssuer('Ana Maria Exemplo', 'CPF', '529.982.247-25'));
});

test('RN-IAM-001: another clinic is never found: its header is CLINIC_NOT_FOUND and its logo is none', function (): void {
    $other = IdentityInput::account(ClinicInput::cnpj(2), 'rafael.couto@outra.example');
    LogoInput::stored($other['clinic'], $other['user']);

    expect(InTenant::run($this->clinic, fn () => ($this->headers)()->logo($other['clinic'])))->toBeNull();
    expect(fn () => InTenant::run($this->clinic, fn () => ($this->headers)()->header($other['clinic'])))
        ->toThrow(function (DomainException $e): void {
            expect($e->errorCode)->toBe('CLINIC_NOT_FOUND');
        });
    expect(fn () => InTenant::run($this->clinic, fn () => ($this->headers)()->issuer($other['clinic'])))
        ->toThrow(function (DomainException $e): void {
            expect($e->errorCode)->toBe('CLINIC_NOT_FOUND');
        });
});
