<?php

declare(strict_types=1);

namespace Tests\Support\Storage;

use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;

/** FileStorage in memory, for tests that look at what was stored or deleted. */
final class InMemoryFileStorage implements FileStorage
{
    /** @var array<string, array{bytes: string, media_type: string}> */
    public array $objects = [];

    /** How many objects were written, deleted or not. */
    public int $puts = 0;

    public function put(StorageKey $key, mixed $contents, string $mediaType): void
    {
        $this->puts++;
        $this->objects[(string) $key] = ['bytes' => (string) stream_get_contents($contents), 'media_type' => $mediaType];
    }

    public function read(StorageKey $key): mixed
    {
        if (! isset($this->objects[(string) $key])) {
            throw DomainException::notFound('FILE_NOT_STORED', 'Arquivo não encontrado no armazenamento.');
        }

        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $this->objects[(string) $key]['bytes']);
        rewind($stream);

        return $stream;
    }

    public function delete(StorageKey $key): void
    {
        unset($this->objects[(string) $key]);
    }

    public function exists(StorageKey $key): bool
    {
        return isset($this->objects[(string) $key]);
    }
}
