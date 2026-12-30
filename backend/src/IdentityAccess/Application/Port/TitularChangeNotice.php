<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The e-mail to the old and the new titular after a change (RN-BKO-025). */
final readonly class TitularChangeNotice
{
    public function __construct(
        public Uuid $changeId,
        public string $clinicName,
        public AccountMember $previous,
        public AccountMember $next,
    ) {}
}
