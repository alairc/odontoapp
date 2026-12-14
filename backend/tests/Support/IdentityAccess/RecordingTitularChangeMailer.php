<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use OdontoApp\IdentityAccess\Application\Port\TitularChangeMailer;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeNotice;

/** Keeps the notices of a titular change instead of mailing them. */
final class RecordingTitularChangeMailer implements TitularChangeMailer
{
    /** @var list<TitularChangeNotice> */
    public array $notices = [];

    public static function install(): self
    {
        $mailer = new self;
        app()->instance(TitularChangeMailer::class, $mailer);

        return $mailer;
    }

    public function send(TitularChangeNotice $notice): void
    {
        $this->notices[] = $notice;
    }
}
