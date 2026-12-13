<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Console;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/** A refusal of a use case on the terminal: the message, the code and each violation. */
final class ErrorReport
{
    public static function of(DomainException $error): string
    {
        $lines = ["{$error->getMessage()} ({$error->errorCode})"];

        foreach ($error->violations as $violation) {
            /** @var Violation $violation */
            $lines[] = '  - '.($violation->field === null ? '' : "{$violation->field}: ")."{$violation->message} ({$violation->code})";
        }

        return implode("\n", $lines);
    }
}
