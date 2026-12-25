<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The price of a procedure in a table, in cents, or null to take it away (RN-CAT-004, RN-CAT-015). */
final class PriceRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['price_cents' => ['present', 'nullable', 'integer']];
    }

    public function cents(): ?int
    {
        return $this->input('price_cents') === null ? null : $this->integer('price_cents');
    }
}
