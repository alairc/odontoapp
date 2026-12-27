<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Logo;

use OdontoApp\Clinics\Domain\Logo\ClinicLogo;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\Clinics\Domain\Logo\LogoType;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Throwable;

/**
 * The titular sends the clinic's logo, in Dados da clínica (RN-PRO-044,
 * D-075): PNG or JPEG by the content, up to 2 MB, outside the quota of the
 * exams (D-082). A new logo replaces the current one, whose object is deleted
 * once the change is recorded. If recording fails, the new object is deleted
 * and the current logo stays.
 *
 * @phpstan-import-type ClinicLogoData from ClinicLogoView
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-IAM-007, D-082); checked here.')]
final readonly class ChangeClinicLogo
{
    public function __construct(
        private ClinicLogoRepository $logos,
        private FileStorage $storage,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  resource|null  $contents  the bytes, read from the start; null when no file came
     * @return ClinicLogoData
     *
     * @throws DomainException CLINIC_DATA_TITULAR_ONLY, VALIDATION_FAILED (file) or FILE_STORAGE_UNAVAILABLE
     */
    public function handle(Actor $actor, mixed $contents, int $sizeBytes): array
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('CLINIC_DATA_TITULAR_ONLY', 'Só o titular da conta altera os dados da clínica.');
        }

        $type = $this->typeOf($contents, $sizeBytes);
        $now = $this->clock->now();
        $logo = ClinicLogo::upload(Uuid::generate($this->clock), $actor->clinicId, $type, $sizeBytes, $actor->userId, $now);

        /** @var resource $contents */
        $this->storage->put($logo->storageKey(), $contents, $type->mediaType());

        try {
            $previous = $this->transactions->transactional(function () use ($actor, $logo): ?ClinicLogo {
                $previous = $this->logos->findForUpdate($actor->clinicId);
                $this->logos->replace($logo);

                $this->audit->record(new AuditEntry('clinics.logo_changed', 'clinics.clinic', $actor->clinicId, $actor->userId, [
                    'type' => $logo->type->value,
                    'size_bytes' => $logo->sizeBytes,
                ]));

                return $previous;
            });
        } catch (Throwable $error) {
            $this->forget($logo);

            throw $error;
        }

        if ($previous !== null) {
            $this->forget($previous);
        }

        return ClinicLogoView::of($logo, $now->getTimezone());
    }

    /**
     * The size within the limits and the type by the first bytes.
     *
     * @param  resource|null  $contents
     *
     * @throws DomainException VALIDATION_FAILED (file)
     */
    private function typeOf(mixed $contents, int $sizeBytes): LogoType
    {
        if (! is_resource($contents)) {
            throw self::invalid('CLINIC_LOGO_REQUIRED', 'Escolha uma imagem.');
        }

        try {
            ClinicLogo::assertSize($sizeBytes);
        } catch (DomainException $error) {
            throw self::invalid($error->errorCode, $error->getMessage());
        }

        $head = (string) fread($contents, LogoType::HEAD_BYTES);
        rewind($contents);

        return LogoType::detect($head)
            ?? throw self::invalid('CLINIC_LOGO_TYPE_NOT_ALLOWED', 'Envie uma imagem PNG ou JPEG.');
    }

    /** Deletes an object no row points to; a failure leaves an orphan, not an error (T-211). */
    private function forget(ClinicLogo $logo): void
    {
        try {
            $this->storage->delete($logo->storageKey());
        } catch (Throwable) {
            // The object stays without a row and is never shown; a later sweep may remove it.
        }
    }

    private static function invalid(string $code, string $message): DomainException
    {
        return DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation($code, $message, 'file'));
    }
}
