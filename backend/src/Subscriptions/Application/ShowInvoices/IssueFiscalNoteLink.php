<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowInvoices;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoices;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;

/** A 5-minute link to the PDF or XML of a fiscal note (RN-ASS-057, ADR-0017 §2). The download asks the session again. */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class IssueFiscalNoteLink
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicInvoices $invoices,
        private SignedLinks $links,
        private Clock $clock,
    ) {}

    /** The resource the link signs. */
    public static function resource(Uuid $invoiceId, FiscalFileKind $kind): string
    {
        return "subscriptions/fiscal-note/{$invoiceId->value}/{$kind->value}";
    }

    public static function notFound(): DomainException
    {
        return DomainException::notFound('FISCAL_NOTE_NOT_FOUND', 'Nota fiscal não encontrada.');
    }

    /**
     * @return array{url: string, expires_at: string}
     *
     * @throws DomainException FORBIDDEN or FISCAL_NOTE_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $invoiceId, string $kind): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL));

        $kind = FiscalFileKind::tryFrom($kind) ?? throw self::notFound();
        $this->invoices->fiscalFile($invoiceId, $kind) ?? throw self::notFound();
        $link = $this->links->sign(self::resource($invoiceId, $kind));

        return [
            'url' => "/api/v1/subscription/invoices/{$invoiceId->value}/fiscal-note/{$kind->value}/content?{$link->query()}",
            'expires_at' => (new DateTimeImmutable("@{$link->expires}"))->setTimezone($this->clock->now()->getTimezone())->format(DateTimeInterface::ATOM),
        ];
    }
}
