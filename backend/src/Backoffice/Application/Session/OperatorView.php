<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

/** The operator as the screens show them. */
final readonly class OperatorView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public int $recoveryCodesLeft,
    ) {}
}
