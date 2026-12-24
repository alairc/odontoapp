<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\ListUsers\ListUsers;
use OdontoApp\IdentityAccess\Application\ListUsers\MemberView;
use OdontoApp\IdentityAccess\Application\ListUsers\PendingInvitationView;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Interfaces\Http\Iso8601;

/** GET /api/v1/users: the users of the clinic and the open invitations, with users.view. */
final readonly class ListUsersController
{
    public function __construct(
        private ListUsers $listUsers,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        $list = $this->listUsers->handle($this->actor->get());

        return new JsonResponse(['data' => [
            'users' => array_map(static fn (MemberView $member): array => [
                'user_id' => $member->userId->value,
                'name' => $member->name,
                'email' => $member->email,
                'kind' => $member->kind,
                'titular' => $member->titular,
                'agenda_color' => $member->agendaColor,
                'cro_number' => $member->croNumber,
                'cro_state' => $member->croState,
                'joined_at' => Iso8601::utc($member->joinedAt),
                'removed_at' => $member->removedAt === null ? null : Iso8601::utc($member->removedAt),
                'may_remove' => $member->mayRemove,
                'may_reactivate' => $member->mayReactivate,
            ], $list->members),
            'invitations' => array_map(static fn (PendingInvitationView $invitation): array => [
                'invitation_id' => $invitation->invitationId->value,
                'name' => $invitation->name,
                'email' => $invitation->email,
                'kind' => $invitation->kind,
                'issued_at' => Iso8601::utc($invitation->issuedAt),
                'expires_at' => Iso8601::utc($invitation->expiresAt),
                'expired' => $invitation->expired($list->now),
            ], $list->invitations),
        ]], 200, ['Cache-Control' => 'no-store']);
    }
}
