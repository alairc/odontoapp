<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;

/**
 * The keys of the v1 catalog whose modules do not exist yet (T-079). Each one
 * moves to the Contracts\Permissions of its module when the module is created,
 * with the same key and text; the catalog keeps the 20 keys (ADR-0015 §1).
 */
final class PlannedModulePermissions
{
    /**
     * @return list<PermissionDefinition>
     */
    public static function definitions(): array
    {
        return [
            new PermissionDefinition('patients.manage', 'Pacientes', 'Cadastrar e editar pacientes'),
            new PermissionDefinition('patients.delete', 'Pacientes', 'Excluir pacientes'),
            new PermissionDefinition('schedule.manage', 'Agenda', 'Agendar, remarcar, mudar status e observação em qualquer agenda'),
            new PermissionDefinition('schedule.configure', 'Agenda', 'Grade de horários, bloqueios e feriados da clínica'),
            new PermissionDefinition('clinical.view', 'Prontuário', 'Ver evoluções, anamnese, exames, receitas e atestados'),
            new PermissionDefinition('clinical.write', 'Prontuário', 'Registrar e corrigir evoluções, anamnese e exames'),
            new PermissionDefinition('clinical.documents', 'Prontuário', 'Emitir receitas e atestados (também exige ser Profissional com CRO)'),
            new PermissionDefinition('plans.view', 'Planos', 'Ver planos e parcelas'),
            new PermissionDefinition('plans.create', 'Planos', 'Criar plano/orçamento'),
            new PermissionDefinition('plans.edit_any', 'Planos', 'Editar plano de qualquer responsável'),
            new PermissionDefinition('plans.delete_any', 'Planos', 'Excluir/cancelar plano de qualquer responsável'),
            new PermissionDefinition('plans.change_responsible', 'Planos', 'Escolher ou trocar o profissional responsável'),
            new PermissionDefinition('payments.manage', 'Financeiro', 'Registrar, alterar e estornar pagamentos'),
            new PermissionDefinition('reports.financial', 'Financeiro', 'Indicadores financeiros do painel e relatório de inadimplentes'),
            new PermissionDefinition('reports.view', 'Relatórios', 'Relatórios de pacientes (aniversariantes, retorno, atendidos)'),
            new PermissionDefinition('catalog.manage', 'Catálogos', 'Procedimentos, grupos, tabelas de preço, modelos de evolução/receita, exames'),
        ];
    }
}
