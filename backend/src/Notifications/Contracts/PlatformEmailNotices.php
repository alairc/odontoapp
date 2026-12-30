<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Contracts;

/**
 * Records an e-mail to someone who has no account yet, such as the owner of a
 * sign-up (ADR-0012 §9). The same guarantees and limits of EmailNotices,
 * without a TenantContext: the key is unique in the whole platform.
 */
interface PlatformEmailNotices
{
    /** The same key twice records one notice (RN-NOT-004). */
    public function queue(EmailNotice $notice): void;
}
