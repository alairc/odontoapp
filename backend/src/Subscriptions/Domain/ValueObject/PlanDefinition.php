<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;

/** A plan as the operator describes it (RN-ASS-002), whole and valid. */
final readonly class PlanDefinition
{
    public const int NAME_MAX = 60;

    public const int DESCRIPTION_MAX = 500;

    private function __construct(
        public FreeText $name,
        public FreeText $description,
        public PlanTerms $terms,
        public bool $visibleOnSite,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public static function fromInput(
        string $name,
        string $description,
        ?int $priceCents,
        string $period,
        ?int $maxProfessionals,
        ?int $maxUsers,
        ?int $maxExamStorageGb,
        bool $visibleOnSite,
    ): self {
        $violations = new Violations;

        $nameText = $violations->collect('name', static fn (): FreeText => new FreeText($name, self::NAME_MAX));
        $descriptionText = $violations->collect('description', static fn (): FreeText => new FreeText($description, self::DESCRIPTION_MAX));
        $price = $violations->collect('price', static fn (): Money => self::price($priceCents, $visibleOnSite));
        $billing = $violations->collect('billing_period', static fn (): BillingPeriod => BillingPeriod::tryFrom($period)
            ?? throw DomainException::businessRule('PLAN_PERIOD_INVALID', 'Escolha mensal ou anual.'));
        $limits = $violations->collectAll(static fn (): PlanLimits => new PlanLimits($maxProfessionals, $maxUsers, $maxExamStorageGb));

        $violations->throwIfAny();

        /** @var FreeText $nameText */
        /** @var FreeText $descriptionText */
        /** @var Money $price */
        /** @var BillingPeriod $billing */
        /** @var PlanLimits $limits */
        return new self($nameText, $descriptionText, new PlanTerms($price, $billing, $limits), $visibleOnSite);
    }

    private static function price(?int $cents, bool $visibleOnSite): Money
    {
        if ($cents === null) {
            throw DomainException::businessRule('PLAN_PRICE_REQUIRED', 'Informe o preço.');
        }

        if ($cents < 0) {
            throw DomainException::businessRule('PLAN_PRICE_INVALID', 'Informe o preço em reais, por exemplo 199,90.');
        }

        if ($cents === 0 && $visibleOnSite) {
            throw DomainException::businessRule('PLAN_FREE_ON_SITE', 'Plano com preço zero não pode aparecer no site.');
        }

        return Money::fromCents($cents);
    }
}
