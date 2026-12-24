<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use PHPUnit\Framework\AssertionFailedError;

/** Keeps the invitations instead of mailing them, so a test can follow the link. */
final class RecordingInvitationMailer implements InvitationMailer
{
    /** @var list<InvitationLetter> */
    public array $letters = [];

    public function send(InvitationLetter $letter): void
    {
        $this->letters[] = $letter;
    }

    public function last(): InvitationLetter
    {
        return $this->letters[array_key_last($this->letters) ?? throw new AssertionFailedError('No invitation was mailed.')];
    }
}
