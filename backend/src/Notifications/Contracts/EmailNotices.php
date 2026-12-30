<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Contracts;

/**
 * Records an e-mail to be sent soon after, with new attempts when the mail
 * server fails (RN-NOT-001, RN-NOT-003, ADR-0012).
 *
 * Called inside the caller's transaction and TenantContext: when the
 * transaction rolls back, there is no notice. Never for an e-mail with a
 * secret link or code (RN-NOT-002).
 */
interface EmailNotices
{
    /** The same key twice in an account records one notice (RN-NOT-004). */
    public function queue(EmailNotice $notice): void;
}
