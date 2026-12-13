<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Concerns;

use Filament\Notifications\Notification;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A refusal of a use case on a backoffice screen (ADR-0016 §6): each violation
 * goes to its field; a refusal without a field becomes a notification with
 * the same code as the API.
 */
trait ShowsDomainErrors
{
    /**
     * @template T
     *
     * @param  callable(): T  $useCase
     * @param  array<string, string>  $fields  field of the use case => field of the form
     * @return T|null null when refused
     */
    protected function runUseCase(callable $useCase, array $fields = [], string $fallbackField = ''): mixed
    {
        try {
            return $useCase();
        } catch (DomainException $error) {
            $this->showDomainError($error, $fields, $fallbackField);

            return null;
        }
    }

    /**
     * @param  array<string, string>  $fields
     */
    protected function showDomainError(DomainException $error, array $fields, string $fallbackField): void
    {
        $shown = false;

        foreach ($error->violations as $violation) {
            $field = $fields[$violation->field ?? ''] ?? null;

            if ($field !== null) {
                $this->addError($field, $violation->message);
                $shown = true;
            }
        }

        if (! $shown && $error->violations === [] && $fallbackField !== '') {
            $this->addError($fallbackField, $error->getMessage());
            $shown = true;
        }

        if (! $shown) {
            Notification::make()
                ->title($error->getMessage())
                ->body("Código: {$error->errorCode}")
                ->danger()
                ->send();
        }
    }
}
