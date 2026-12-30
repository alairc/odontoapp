<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** A limit of the plan asked for that is below what the clinic uses (RN-ASS-011). */
final readonly class ExceededLimit
{
    public const string PROFESSIONALS = 'professionals';

    public const string USERS = 'users';

    /** In bytes; counted on the day of the request. */
    public const string EXAM_STORAGE = 'exam_storage';

    public function __construct(
        public string $limit,
        public int $used,
        public int $max,
    ) {}
}
