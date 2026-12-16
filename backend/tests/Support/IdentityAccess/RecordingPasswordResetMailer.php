<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use OdontoApp\IdentityAccess\Application\Port\PasswordResetLetter;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetMailer;
use PHPUnit\Framework\AssertionFailedError;

/** Keeps the password reset e-mails instead of mailing them, so a test can follow the link. */
final class RecordingPasswordResetMailer implements PasswordResetMailer
{
    /** @var list<PasswordResetLetter> */
    public array $letters = [];

    public function send(PasswordResetLetter $letter): void
    {
        $this->letters[] = $letter;
    }

    public function last(): PasswordResetLetter
    {
        return $this->letters[array_key_last($this->letters) ?? throw new AssertionFailedError('No password reset e-mail was sent.')];
    }

    /** Puts a new recorder in the container and returns it. */
    public static function install(): self
    {
        $mailer = new self;
        app()->instance(PasswordResetMailer::class, $mailer);

        return $mailer;
    }
}
