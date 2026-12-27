<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The bytes of a result file, by a signed link still valid and the session of
 * a user of the clinic with clinical.view (RN-PRO-030, ADR-0017 §3): a link
 * altered or expired is refused (403, CA-PRO-003), a file of another clinic
 * is not found (404). Each download is audited, without the content.
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class DownloadExamFile
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ExamFileRepository $files,
        private FileStorage $storage,
        private SignedLinks $links,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, EXAM_FILE_LINK_INVALID (403), EXAM_FILE_NOT_FOUND, EXAM_REQUEST_NOT_FOUND,
     *                         FILE_NOT_STORED or FILE_STORAGE_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $fileId, ?string $expires, ?string $signature): ExamFileDownload
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        if (! $this->links->verify(IssueExamFileLink::resource($fileId), $expires ?? '', $signature ?? '')) {
            throw DomainException::notAllowed('EXAM_FILE_LINK_INVALID', 'O link do arquivo expirou ou não é válido. Abra o arquivo de novo.');
        }

        $file = $this->files->get($fileId);
        $this->desk->get($file->requestId());
        $contents = $this->storage->read($file->storageKey());

        $this->audit->record(new AuditEntry('clinical.exam_file_downloaded', 'clinical.exam_file', $file->id(), $actor->userId, [
            'patient_id' => $file->patientId()->value,
            'request_id' => $file->requestId()->value,
        ]));

        return new ExamFileDownload($contents, $file->type()->mediaType(), $file->name()->value, $file->sizeBytes(), $file->type()->inline());
    }
}
