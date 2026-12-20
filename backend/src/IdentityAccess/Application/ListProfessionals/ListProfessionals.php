<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ListProfessionals;

use OdontoApp\IdentityAccess\Application\ListUsers\MemberView;
use OdontoApp\IdentityAccess\Application\Port\MemberDirectory;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The active professionals of the clinic, by name: the dentist of reference
 * of a patient (RN-PAC-009) and, later, the columns of the agenda. Only the
 * name and the agenda colour: no e-mail, CRO or permissions (T-151).
 */
#[NoPermissionRequired(reason: 'Every member picks a professional of their clinic (patient, agenda); only name and colour are shown (T-151).')]
final readonly class ListProfessionals
{
    public function __construct(private MemberDirectory $directory) {}

    /**
     * @return list<ProfessionalView>
     */
    public function handle(): array
    {
        $active = array_filter(
            $this->directory->members(),
            static fn (MemberView $member): bool => $member->kind === 'professional' && $member->removedAt === null,
        );
        $views = array_map(static fn (MemberView $member): ProfessionalView => new ProfessionalView($member->userId->value, $member->name, $member->agendaColor), $active);
        usort($views, static fn (ProfessionalView $a, ProfessionalView $b): int => strcoll($a->name, $b->name));

        return $views;
    }
}
