<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;

/**
 * The keys of the v1 catalog whose modules do not exist yet (T-079). Each one
 * moves to the Contracts\Permissions of its module when the module is created,
 * with the same key and text; the catalog keeps the 20 keys (ADR-0015 §1).
 * Patients left the list in phase 3 (Patients\Contracts\Permissions),
 * Scheduling in phase 4 (Scheduling\Contracts\Permissions),
 * ClinicalRecords in phase 5 (ClinicalRecords\Contracts\Permissions),
 * Catalog in phase 6 (Catalog\Contracts\Permissions) and TreatmentPlans in
 * phase 7 (TreatmentPlans\Contracts\Permissions).
 */
final class PlannedModulePermissions
{
    /**
     * @return list<PermissionDefinition>
     */
    public static function definitions(): array
    {
        return [
            new PermissionDefinition('payments.manage', 'Financeiro', 'Registrar, alterar e estornar pagamentos'),
            new PermissionDefinition('reports.financial', 'Financeiro', 'Indicadores financeiros do painel e relatório de inadimplentes'),
            new PermissionDefinition('reports.view', 'Relatórios', 'Relatórios de pacientes (aniversariantes, retorno, atendidos)'),
        ];
    }
}
