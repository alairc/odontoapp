<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Concerns;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use OdontoApp\Backoffice\Application\Session\ConfirmStepUp;
use OdontoApp\Shared\Application\Audit\AuditReason;

/**
 * The end of the modal of a sensitive action (RN-BKO-016): the reason and a
 * new code of the authenticator. The screen confirms the code first; the use
 * case checks again that it is recent, so a direct call cannot skip it
 * (ADR-0016 §4).
 */
trait ConfirmsStepUp
{
    use ShowsDomainErrors;

    /** @return list<Textarea|TextInput> */
    protected static function stepUpFields(): array
    {
        return [
            Textarea::make('reason')->label('Motivo')->markAsRequired()->rows(2)
                ->helperText('Fica na auditoria. Até '.AuditReason::MAX_LENGTH.' caracteres.'),
            self::codeField(),
        ];
    }

    /** Only the code, for an action without a reason (a plan, RN-BKO-016). */
    protected static function codeField(): TextInput
    {
        return TextInput::make('code')->label('Código do autenticador')->markAsRequired()->autocomplete('one-time-code')
            ->helperText('Os 6 dígitos do aplicativo autenticador.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return bool false when the code was refused, with the error on its field
     */
    protected function confirmStepUp(array $data, string $statePath): bool
    {
        $code = is_scalar($data['code'] ?? null) ? (string) $data['code'] : '';

        return $this->runUseCase(static function () use ($code): bool {
            app(ConfirmStepUp::class)->handle($code, (string) request()->ip());

            return true;
        }, fallbackField: "{$statePath}.code") === true;
    }
}
