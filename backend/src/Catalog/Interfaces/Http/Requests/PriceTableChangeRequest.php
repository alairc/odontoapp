<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

/** A change of a price table: its name and whether it is active (RN-CAT-013). */
final class PriceTableChangeRequest extends VersionedNameRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'active' => ['required', 'boolean'],
        ];
    }

    public function active(): bool
    {
        return $this->boolean('active');
    }
}
