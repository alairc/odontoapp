<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use Throwable;

/**
 * FileStorage over the private S3 bucket of the "files" disk (ADR-0007 §2,
 * ADR-0017). The only class that touches Laravel's filesystem (ADR-0007,
 * conformity). Objects are private: no visibility, no public URL.
 */
final readonly class S3FileStorage implements FileStorage
{
    public const string DISK = 'files';

    public function __construct(private FilesystemManager $filesystems) {}

    public function put(StorageKey $key, mixed $contents, string $mediaType): void
    {
        $this->guard(fn (): bool => $this->disk()->writeStream($key->value, $contents, ['ContentType' => $mediaType]));
    }

    public function read(StorageKey $key): mixed
    {
        if (! $this->exists($key)) {
            throw DomainException::notFound('FILE_NOT_STORED', 'Arquivo não encontrado.');
        }

        $stream = $this->guard(fn (): mixed => $this->disk()->readStream($key->value));

        if (! is_resource($stream)) {
            throw DomainException::unavailable('FILE_STORAGE_UNAVAILABLE', 'O armazenamento de arquivos não respondeu.');
        }

        return $stream;
    }

    public function delete(StorageKey $key): void
    {
        $this->guard(fn (): bool => $this->disk()->delete($key->value));
    }

    public function exists(StorageKey $key): bool
    {
        return $this->guard(fn (): bool => $this->disk()->exists($key->value));
    }

    private function disk(): Filesystem
    {
        return $this->filesystems->disk(self::DISK);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    private function guard(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $e) {
            // Flysystem's exceptions, and the AWS SDK's when the endpoint is unreachable.
            throw DomainException::unavailable('FILE_STORAGE_UNAVAILABLE', 'O armazenamento de arquivos não respondeu.', $e);
        }
    }
}
