<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ManageInvoices;

use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalFileData;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;
use Throwable;

/** The PDF and the XML of the fiscal notes in the private storage, out of the quota of the exams (RN-ASS-057). */
final readonly class FiscalFiles
{
    public function __construct(
        private FileStorage $storage,
        private Clock $clock,
    ) {}

    public static function key(Uuid $clinicId, Uuid $fileId): StorageKey
    {
        return new StorageKey($clinicId, 'subscriptions/fiscal-notes', $fileId);
    }

    /**
     * The size within 5 MB and the type by the content.
     *
     * @throws DomainException FISCAL_FILE_TOO_LARGE or FISCAL_FILE_TYPE_NOT_ALLOWED
     */
    public static function check(FiscalFileData $file, FiscalFileKind $kind): FiscalFileData
    {
        if ($file->sizeBytes > FiscalFileKind::MAX_BYTES) {
            throw DomainException::businessRule('FISCAL_FILE_TOO_LARGE', 'O arquivo pode ter no máximo 5 MB.');
        }

        $head = (string) fread($file->contents, FiscalFileKind::HEAD_BYTES);
        rewind($file->contents);

        return $kind->matches($head)
            ? $file
            : throw DomainException::businessRule('FISCAL_FILE_TYPE_NOT_ALLOWED', $kind === FiscalFileKind::Pdf ? 'Envie um arquivo PDF.' : 'Envie um arquivo XML.');
    }

    public function store(Uuid $clinicId, FiscalFileData $file, FiscalFileKind $kind): Uuid
    {
        $id = Uuid::generate($this->clock);
        $this->storage->put(self::key($clinicId, $id), $file->contents, $kind->mediaType());

        return $id;
    }

    /** A failure here leaves an orphan, not an error. */
    public function forget(Uuid $clinicId, Uuid ...$ids): void
    {
        foreach ($ids as $id) {
            try {
                $this->storage->delete(self::key($clinicId, $id));
            } catch (Throwable) {
                // The object stays without a row; a later sweep may remove it.
            }
        }
    }
}
