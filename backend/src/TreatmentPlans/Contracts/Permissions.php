<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts;

/**
 * The permissions TreatmentPlans owns (PRD-001 §2.3, area Planos), as plain
 * data, like Catalog\Contracts\Permissions. They left IdentityAccess's planned
 * list with the same keys and texts (T-079).
 */
final class Permissions
{
    public const string PLANS_VIEW = 'plans.view';

    public const string PLANS_CREATE = 'plans.create';

    public const string PLANS_EDIT_ANY = 'plans.edit_any';

    public const string PLANS_DELETE_ANY = 'plans.delete_any';

    public const string PLANS_CHANGE_RESPONSIBLE = 'plans.change_responsible';

    /**
     * Key, area shown on screen and description, in the order of the screen.
     *
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::PLANS_VIEW, 'area' => 'Planos', 'description' => 'Ver planos e parcelas'],
            ['key' => self::PLANS_CREATE, 'area' => 'Planos', 'description' => 'Criar plano/orçamento'],
            ['key' => self::PLANS_EDIT_ANY, 'area' => 'Planos', 'description' => 'Editar plano de qualquer responsável'],
            ['key' => self::PLANS_DELETE_ANY, 'area' => 'Planos', 'description' => 'Excluir/cancelar plano de qualquer responsável'],
            ['key' => self::PLANS_CHANGE_RESPONSIBLE, 'area' => 'Planos', 'description' => 'Escolher ou trocar o profissional responsável'],
        ];
    }
}
