<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Storage;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;

/**
 * Port to the private file storage (ADR-0007 §1, ADR-0017). Modules never
 * touch the Storage facade. A failure of the storage itself is a
 * DomainException of kind Unavailable (FILE_STORAGE_UNAVAILABLE, 503).
 */
interface FileStorage
{
    /**
     * Stores the stream as it came, without any change (RN-PRO-032).
     *
     * @param  resource  $contents  readable stream, read to the end
     *
     * @throws DomainException
     */
    public function put(StorageKey $key, mixed $contents, string $mediaType): void;

    /**
     * @return resource readable stream; the caller closes it
     *
     * @throws DomainException FILE_NOT_STORED (404) when nothing is stored under the key
     */
    public function read(StorageKey $key): mixed;

    /** @throws DomainException */
    public function delete(StorageKey $key): void;

    /** @throws DomainException */
    public function exists(StorageKey $key): bool;
}
