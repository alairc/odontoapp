<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFile;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileType;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuotas;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;
use OdontoApp\ClinicalRecords\Domain\ValueObject\FileName;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Throwable;

/**
 * Sends one result file to an exam request, with clinical.write, by any user
 * of the clinic (D-082), one file per call (ADR-0017 §2). The type comes from
 * the content (RN-PRO-031), the file is kept as sent (RN-PRO-032) in private
 * storage (RN-PRO-030), and the clinic's quota is reserved under a row lock
 * (RN-PRO-034). An annulled request takes no file. If recording fails, the
 * stored object is deleted.
 *
 * @phpstan-import-type ExamRequestData from ExamRequestView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class UploadExamFile
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ExamRequestRepository $requests,
        private ExamFileRepository $files,
        private ExamStorageUsage $usage,
        private ExamStorageQuotas $quotas,
        private FileStorage $storage,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  resource|null  $contents  the bytes, read from the start; null when no file came
     * @return ExamRequestData the request with its files
     *
     * @throws DomainException FORBIDDEN, EXAM_REQUEST_NOT_FOUND, EXAM_REQUEST_ANNULLED, PLAN_LIMIT_REACHED,
     *                         FILE_STORAGE_UNAVAILABLE or VALIDATION_FAILED (file)
     */
    public function handle(Actor $actor, Uuid $requestId, mixed $contents, ?string $clientName, int $sizeBytes): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $request = $this->desk->get($requestId);

        if ($request->isAnnulled()) {
            throw DomainException::businessRule('EXAM_REQUEST_ANNULLED', 'Esta solicitação foi anulada: não recebe arquivos.');
        }

        $type = $this->typeOf($contents, $sizeBytes);
        $quota = $this->quotas->current();
        $quota->assertFits($this->usage->usedBytes(), $sizeBytes);

        $file = ExamFile::upload(Uuid::generate($this->clock), $this->tenant->clinicId(), $request->id(), $request->patientId(), $type, new FileName($clientName ?? ''), $sizeBytes, $actor->userId, $this->clock->now());

        /** @var resource $contents */
        $this->storage->put($file->storageKey(), $contents, $type->mediaType());

        try {
            return $this->transactions->transactional(function () use ($actor, $file, $quota): array {
                $this->usage->reserve($quota, $file->sizeBytes());

                $request = $this->desk->getForUpdate($file->requestId());
                $request->attachResult();
                $this->requests->save($request);
                $this->files->save($file);

                $this->audit->record(new AuditEntry('clinical.exam_file_uploaded', 'clinical.exam_file', $file->id(), $actor->userId, [
                    'patient_id' => $file->patientId()->value,
                    'request_id' => $file->requestId()->value,
                    'type' => $file->type()->value,
                    'size_bytes' => $file->sizeBytes(),
                ]));

                return $this->desk->view($request);
            });
        } catch (Throwable $error) {
            $this->forget($file);

            throw $error;
        }
    }

    /**
     * The size within the limits and the type by the first bytes (RN-PRO-031).
     *
     * @param  resource|null  $contents
     *
     * @throws DomainException VALIDATION_FAILED (file)
     */
    private function typeOf(mixed $contents, int $sizeBytes): ExamFileType
    {
        if (! is_resource($contents)) {
            throw self::invalid('EXAM_FILE_REQUIRED', 'Escolha um arquivo.');
        }

        try {
            ExamFile::assertSize($sizeBytes);
        } catch (DomainException $error) {
            throw self::invalid($error->errorCode, $error->getMessage());
        }

        $head = (string) fread($contents, ExamFileType::HEAD_BYTES);
        rewind($contents);

        return ExamFileType::detect($head)
            ?? throw self::invalid('EXAM_FILE_TYPE_NOT_ALLOWED', 'Envie JPEG, PNG, HEIC, PDF ou DICOM.');
    }

    /** Deletes the stored object of a file that was not recorded; a failure here leaves an orphan, not an error. */
    private function forget(ExamFile $file): void
    {
        try {
            $this->storage->delete($file->storageKey());
        } catch (Throwable) {
            // The object stays without a row; it counts nowhere and a later sweep may remove it.
        }
    }

    private static function invalid(string $code, string $message): DomainException
    {
        return DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation($code, $message, 'file'));
    }
}
