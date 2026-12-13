<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

/** The ResourceRules the modules register in their service providers. */
final class ResourceRules
{
    /** @var list<ResourceRule> */
    private array $rules = [];

    public function register(ResourceRule $rule): void
    {
        $this->rules[] = $rule;
    }

    /**
     * @return list<ResourceRule>
     */
    public function all(): array
    {
        return $this->rules;
    }
}
