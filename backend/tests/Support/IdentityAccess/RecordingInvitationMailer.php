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

    /** Set to false to act as a mail server that is down. */
    public bool $works = true;

    public function send(InvitationLetter $letter): bool
    {
        $this->letters[] = $letter;

        return $this->works;
    }

    public function last(): InvitationLetter
    {
        return $this->letters[array_key_last($this->letters) ?? throw new AssertionFailedError('No invitation was mailed.')];
    }
}
