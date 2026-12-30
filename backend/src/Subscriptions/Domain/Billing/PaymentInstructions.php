<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Billing;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/** How to pay, as the operator typed it (RN-ASS-052): PIX key, bank data or a link. Keeps the lines. */
final readonly class PaymentInstructions
{
    public const int MAX_LENGTH = 2000;

    public string $text;

    /**
     * @throws DomainException PAYMENT_INSTRUCTIONS_REQUIRED or PAYMENT_INSTRUCTIONS_TOO_LONG
     */
    public function __construct(string $text)
    {
        $this->text = trim(str_replace("\r\n", "\n", $text));

        if ($this->text === '') {
            throw self::invalid('PAYMENT_INSTRUCTIONS_REQUIRED', 'Escreva as instruções de pagamento.');
        }

        if (mb_strlen($this->text) > self::MAX_LENGTH) {
            throw self::invalid('PAYMENT_INSTRUCTIONS_TOO_LONG', 'Use no máximo 2.000 caracteres.');
        }
    }

    private static function invalid(string $code, string $message): DomainException
    {
        return DomainException::businessRule($code, $message, new Violation($code, $message, 'instructions'));
    }
}
