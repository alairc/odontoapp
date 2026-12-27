<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A link to the bytes of a result file, valid for 5 minutes, for a user of
 * the clinic with clinical.view (RN-PRO-030, ADR-0017 §3). The link points to
 * the API, which asks the session again on download.
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class IssueExamFileLink
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ExamFileRepository $files,
        private SignedLinks $links,
        private Clock $clock,
    ) {}

    /** The resource the link signs. */
    public static function resource(Uuid $fileId): string
    {
        return "clinical/exam-file/{$fileId->value}";
    }

    /**
     * @return array{url: string, expires_at: string}
     *
     * @throws DomainException FORBIDDEN, EXAM_FILE_NOT_FOUND or EXAM_REQUEST_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $fileId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $file = $this->files->get($fileId);
        $this->desk->get($file->requestId());
        $link = $this->links->sign(self::resource($file->id()));

        return [
            'url' => "/api/v1/exam-files/{$file->id()->value}/content?{$link->query()}",
            'expires_at' => (new DateTimeImmutable("@{$link->expires}"))->setTimezone($this->clock->now()->getTimezone())->format(DateTimeInterface::ATOM),
        ];
    }
}
