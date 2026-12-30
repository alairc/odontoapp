<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowInvoices;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ManageInvoices\FiscalFiles;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoices;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;

/** The PDF or XML of a fiscal note, by a link still valid and the session of who may see the invoices (RN-ASS-057). */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class DownloadFiscalNote
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicInvoices $invoices,
        private FileStorage $storage,
        private SignedLinks $links,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, FISCAL_NOTE_LINK_INVALID (403), FISCAL_NOTE_NOT_FOUND, FILE_NOT_STORED or FILE_STORAGE_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $invoiceId, string $kind, ?string $expires, ?string $signature): FiscalNoteDownload
    {
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL));

        $kind = FiscalFileKind::tryFrom($kind) ?? throw IssueFiscalNoteLink::notFound();

        if (! $this->links->verify(IssueFiscalNoteLink::resource($invoiceId, $kind), $expires ?? '', $signature ?? '')) {
            throw DomainException::notAllowed('FISCAL_NOTE_LINK_INVALID', 'O link da nota expirou ou não é válido. Baixe a nota de novo.');
        }

        $file = $this->invoices->fiscalFile($invoiceId, $kind) ?? throw IssueFiscalNoteLink::notFound();

        return new FiscalNoteDownload($this->storage->read(FiscalFiles::key($actor->clinicId, $file['file'])), $kind->mediaType(), "nota-fiscal-{$file['note']}.{$kind->value}");
    }
}
