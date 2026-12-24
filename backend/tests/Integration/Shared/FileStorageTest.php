<?php

declare(strict_types=1);

use Illuminate\Filesystem\FilesystemManager;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Storage\S3FileStorage;

/*
 * The S3 adapter against the Garage of the Compose (ADR-0017), on the test
 * bucket. Every key is new, so tests never see each other's objects.
 */

mutates(S3FileStorage::class);

function storageKey(): StorageKey
{
    return new StorageKey(
        new Uuid('01940000-0000-7000-8000-000000000001'),
        'testing/storage',
        Uuid::fromInstant(new DateTimeImmutable, random_bytes(10)),
    );
}

/** @return resource */
function streamOf(string $bytes): mixed
{
    $stream = fopen('php://temp', 'w+b');
    assert($stream !== false);
    fwrite($stream, $bytes);
    rewind($stream);

    return $stream;
}

test('ADR-0017: the storage uses the test bucket of the Compose Garage', function (): void {
    expect(config('filesystems.disks.files.bucket'))->toBe('odonto-files-test')
        ->and(app(FileStorage::class))->toBeInstanceOf(S3FileStorage::class);
});

test('RN-PRO-032: a stored file comes back byte for byte, with its media type', function (): void {
    $storage = app(FileStorage::class);
    $key = storageKey();
    $bytes = random_bytes(4096)."\x00\xFF end";

    $storage->put($key, streamOf($bytes), 'image/png');

    $read = $storage->read($key);
    expect(stream_get_contents($read))->toBe($bytes)
        ->and($storage->exists($key))->toBeTrue()
        ->and(app(FilesystemManager::class)->disk('files')->mimeType($key->value))->toBe('image/png');
    fclose($read);
});

test('RN-PRO-031: a file above the multipart threshold (16 MB) is stored whole', function (): void {
    $storage = app(FileStorage::class);
    $key = storageKey();
    $bytes = str_repeat(random_bytes(1024), 17 * 1024);

    $storage->put($key, streamOf($bytes), 'application/dicom');

    $read = $storage->read($key);
    expect(hash('sha256', (string) stream_get_contents($read)))->toBe(hash('sha256', $bytes));
    fclose($read);
});

test('ADR-0017: a deleted object no longer exists, and reading it is FILE_NOT_STORED (404)', function (): void {
    $storage = app(FileStorage::class);
    $key = storageKey();
    $storage->put($key, streamOf('content'), 'application/pdf');

    $storage->delete($key);

    expect($storage->exists($key))->toBeFalse();
    expect(fn () => $storage->read($key))->toThrow(function (DomainException $e): void {
        expect($e->errorCode)->toBe('FILE_NOT_STORED')
            ->and($e->kind->httpStatus())->toBe(404);
    });
});

test('ADR-0017: an unreachable storage is FILE_STORAGE_UNAVAILABLE (503) in every operation', function (string $operation): void {
    config()->set('filesystems.disks.files.endpoint', 'http://127.0.0.1:9');
    config()->set('filesystems.disks.files.http', ['connect_timeout' => 1]);
    app(FilesystemManager::class)->forgetDisk('files');
    $storage = app(FileStorage::class);
    $key = storageKey();

    $call = match ($operation) {
        'put' => fn () => $storage->put($key, streamOf('x'), 'image/png'),
        'read' => fn () => $storage->read($key),
        'delete' => fn () => $storage->delete($key),
        'exists' => fn () => $storage->exists($key),
    };

    expect($call)->toThrow(function (DomainException $e): void {
        expect($e->errorCode)->toBe('FILE_STORAGE_UNAVAILABLE')
            ->and($e->kind->httpStatus())->toBe(503)
            ->and($e->getPrevious())->not->toBeNull();
    });
})->with(['put', 'read', 'delete', 'exists']);
