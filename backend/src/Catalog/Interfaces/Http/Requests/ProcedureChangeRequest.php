<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use OdontoApp\Catalog\Application\ProcedureInput;

/** A change of a procedure: every field, whether it is active, and the version the user saw (RN-CAT-002, RN-CAT-006). */
final class ProcedureChangeRequest extends ProcedureRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'active' => ['required', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function procedure(): ProcedureInput
    {
        return new ProcedureInput($this->text('group_id'), $this->text('name'), $this->text('code'), $this->text('tuss_code'), $this->boolean('active'));
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
