<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use DateTimeImmutable;
use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\Catalog\Contracts\ProcedureCatalog;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanTerms;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Discount;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;

/**
 * What the plan use cases share: the patient is an active patient of the
 * clinic (another clinic's or a removed one answers 404, ADR-0004), the input
 * is read with every broken field at once (RN-GER-008), and the plans are
 * shown with the names, the table and what the user may do.
 *
 * @phpstan-import-type PlanData from PlanView
 */
final readonly class PlansDesk
{
    public function __construct(
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private PriceTables $tables,
        private ProcedureCatalog $catalog,
        private TreatmentPlanRepository $plans,
        private Authorizer $authorizer,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PATIENT_NOT_FOUND (404)
     */
    public function assertActivePatient(Uuid $patientId): void
    {
        if (! $this->patients->isActivePatient($patientId)) {
            throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');
        }
    }

    /**
     * A plan of an active patient of the clinic.
     *
     * @throws DomainException PLAN_NOT_FOUND (404), also for a removed patient
     */
    public function get(Uuid $id): TreatmentPlan
    {
        $plan = $this->plans->get($id);

        if (! $this->patients->isActivePatient($plan->patientId())) {
            throw DomainException::notFound('PLAN_NOT_FOUND', 'Plano não encontrado.');
        }

        return $plan;
    }

    /**
     * The terms and items typed, for a new draft or the current one, every
     * broken field at once. Choosing a responsible other than oneself needs
     * plans.change_responsible (RN-PLA-002, RN-PLA-032, RN-IAM-026).
     *
     * @return array{0: PlanTerms, 1: list<PlanItem>}
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken field
     */
    public function read(Actor $actor, PlanInput $input, ?TreatmentPlan $current): array
    {
        $violations = new Violations;
        $responsible = $this->responsible($actor, $input->responsibleId, $current, $violations);
        $table = $this->table($input->priceTableId, $current, $violations);
        $date = $this->date($input->planDate, $current, $violations);
        $notes = $violations->collect('notes', static fn (): ?PlanText => PlanText::notes($input->notes));
        $validity = $this->validity($input->validityDays, $current, $violations);
        $discount = $violations->collect('discount', static fn (): ?Discount => Discount::of($input->discountKind, $input->discountValue));
        $items = [];

        $seen = [];

        foreach ($input->items as $n => $item) {
            if ($item->id !== null) {
                if (isset($seen[$item->id])) {
                    $violations->add(new Violation('PLAN_ITEM_REPEATED', 'Este item aparece duas vezes no plano.', "items.{$n}.id"));

                    continue;
                }

                $seen[$item->id] = true;
            }

            $items[] = $this->item("items.{$n}", $item, $table, $current, $violations);
        }

        // Every value left null above added its violation.
        $violations->throwIfAny();

        /** @var Uuid $responsible */
        /** @var Uuid $table */
        /** @var DateTimeImmutable $date */
        /** @var list<PlanItem> $items no item is broken while there is no violation */
        $terms = new PlanTerms($responsible, $table, $date, $notes, $validity, $discount);
        $violations->collectAll(static fn () => TreatmentPlan::check($terms, $items));
        $violations->throwIfAny();

        return [$terms, $items];
    }

    /**
     * A day typed as "Y-m-d" in the clinic; null when left out or invalid,
     * with DATE_INVALID for the latter.
     */
    public function day(?string $value, string $field, Violations $violations): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->clock->timeZone());

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            $violations->add(new Violation('DATE_INVALID', 'Data inválida.', $field));

            return null;
        }

        return $parsed;
    }

    /**
     * Who did a unit (RN-PLA-014): an active Professional of the clinic, by
     * default the user, when they are one.
     */
    public function professional(Actor $actor, ?string $professionalId, Violations $violations): ?Uuid
    {
        if ($professionalId === null) {
            if ($this->users->isActiveProfessional($actor->userId)) {
                return $actor->userId;
            }

            $violations->add(new Violation('EXECUTION_PROFESSIONAL_REQUIRED', 'Escolha o profissional que realizou.', 'professional_id'));

            return null;
        }

        $id = $violations->collect('professional_id', static fn (): Uuid => new Uuid($professionalId));

        if ($id instanceof Uuid && ! $this->users->isActiveProfessional($id)) {
            $violations->add(new Violation('EXECUTION_PROFESSIONAL_INVALID', 'Escolha um profissional ativo da clínica.', 'professional_id'));

            return null;
        }

        return $id;
    }

    /**
     * The items of an approved plan as amended (RN-PLA-033): its items, by
     * id, cancelled ones included, and new ones from the procedures its table
     * offers (RN-PLA-003, RN-PLA-010), every broken field at once.
     *
     * @param  list<PlanItemInput>  $inputs
     * @return list<PlanItem>
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function amendedItems(array $inputs, TreatmentPlan $plan): array
    {
        $violations = new Violations;
        $table = $plan->terms()->priceTableId;
        $items = [];
        $seen = [];

        foreach ($inputs as $n => $input) {
            if ($input->id !== null && isset($seen[$input->id])) {
                $violations->add(new Violation('PLAN_ITEM_REPEATED', 'Este item aparece duas vezes no plano.', "items.{$n}.id"));

                continue;
            }

            if ($input->id !== null) {
                $seen[$input->id] = true;
            }

            $items[] = $this->item("items.{$n}", $input, $table, $plan, $violations);
        }

        $violations->throwIfAny();

        /** @var list<PlanItem> $items no item is broken while there is no violation */
        return $items;
    }

    /** Whether the actor holds the permission, for this plan when given (RN-IAM-025). */
    public function may(Actor $actor, string $permission, ?TreatmentPlan $plan = null): bool
    {
        try {
            $this->authorizer->check($actor, new Permission($permission), $plan);
        } catch (DomainException $error) {
            if ($error->kind === ErrorKind::NotAllowed) {
                return false;
            }

            throw $error;
        }

        return true;
    }

    /**
     * @param  list<TreatmentPlan>  $plans
     * @return list<PlanData>
     */
    public function list(array $plans, Actor $actor): array
    {
        $names = $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), PlanView::userIdsOf($plans)));
        $now = $this->clock->now();
        $views = [];

        foreach ($plans as $plan) {
            $views[] = PlanView::of(
                $plan,
                $names,
                $this->tables->table($plan->terms()->priceTableId),
                $now,
                ($plan->isDraft() || $plan->isUnderway()) && $this->may($actor, Permissions::PLANS_EDIT_ANY, $plan),
                ($plan->isDraft() || $plan->isUnderway()) && $this->may($actor, Permissions::PLANS_DELETE_ANY, $plan),
            );
        }

        return $views;
    }

    /**
     * @return PlanData
     */
    public function view(TreatmentPlan $plan, Actor $actor): array
    {
        return $this->list([$plan], $actor)[0];
    }

    /**
     * Without plans.change_responsible, a Professional who creates a plan is
     * its responsible and a Collaborator cannot create one (RN-IAM-026). A
     * draft keeps its responsible unless another one is chosen (RN-PLA-032).
     * A blank responsible_id arrives as null (ConvertEmptyStringsToNull).
     *
     * @throws DomainException FORBIDDEN without plans.change_responsible
     */
    private function responsible(Actor $actor, ?string $responsibleId, ?TreatmentPlan $current, Violations $violations): ?Uuid
    {
        if ($responsibleId === null) {
            if ($current !== null) {
                return $current->terms()->responsibleId;
            }

            if ($this->users->isActiveProfessional($actor->userId)) {
                return $actor->userId;
            }

            $this->authorizer->check($actor, new Permission(Permissions::PLANS_CHANGE_RESPONSIBLE));
            $violations->add(new Violation('PLAN_RESPONSIBLE_REQUIRED', 'Escolha o profissional responsável pelo plano.', 'responsible_id'));

            return null;
        }

        $id = $violations->collect('responsible_id', static fn (): Uuid => new Uuid($responsibleId));

        if (! $id instanceof Uuid) {
            return null;
        }

        if ($current !== null && $current->isResponsible($id)) {
            return $id;
        }

        if (! $id->equals($actor->userId)) {
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_CHANGE_RESPONSIBLE));
        }

        if (! $this->users->isActiveProfessional($id)) {
            $violations->add(new Violation('PLAN_RESPONSIBLE_INVALID', 'O responsável precisa ser um profissional ativo da clínica.', 'responsible_id'));
        }

        return $id;
    }

    /**
     * An active table of the clinic, by default the Particular (RN-PLA-003).
     * A draft keeps its table, even inactivated since (RN-CAT-014), and may
     * take another active one (RN-PLA-015).
     */
    private function table(?string $tableId, ?TreatmentPlan $current, Violations $violations): ?Uuid
    {
        if ($tableId === null) {
            if ($current !== null) {
                return $current->terms()->priceTableId;
            }

            $particular = $this->tables->particularId();

            if ($particular === null) {
                $violations->add(new Violation('PLAN_PRICE_TABLE_REQUIRED', 'Escolha a tabela de preço do plano.', 'price_table_id'));

                return null;
            }

            return new Uuid($particular);
        }

        $id = $violations->collect('price_table_id', static fn (): Uuid => new Uuid($tableId));

        if (! $id instanceof Uuid) {
            return null;
        }

        if ($current !== null && $current->terms()->priceTableId->equals($id)) {
            return $id;
        }

        if (($this->tables->table($id)['active'] ?? false) !== true) {
            $violations->add(new Violation('PLAN_PRICE_TABLE_INVALID', 'Escolha uma tabela de preço ativa da clínica.', 'price_table_id'));

            return null;
        }

        return $id;
    }

    /** The date of the plan, today in the clinic by default (RN-PLA-004). */
    private function date(?string $date, ?TreatmentPlan $current, Violations $violations): ?DateTimeImmutable
    {
        if ($date === null) {
            return $current?->terms()->planDate ?? $this->clock->today();
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $violations->add(new Violation('PLAN_DATE_INVALID', 'Data inválida.', 'plan_date'));

            return null;
        }

        return $parsed;
    }

    /** Days the budget is valid: 30 by default, from 1 to 365 (RN-PLA-022, RN-PLA-026). */
    private function validity(?int $days, ?TreatmentPlan $current, Violations $violations): int
    {
        if ($days === null) {
            return $current?->terms()->validityDays ?? PlanTerms::DEFAULT_VALIDITY_DAYS;
        }

        if ($days < 1 || $days > PlanTerms::MAX_VALIDITY_DAYS) {
            $violations->add(new Violation('PLAN_VALIDITY_INVALID', 'A validade vai de 1 a 365 dias.', 'validity_days'));
        }

        return $days;
    }

    /**
     * An item of the plan, by its id, or a new one copied from a procedure the
     * plan's table offers (RN-PLA-003, RN-PLA-010); null when a field is broken.
     */
    private function item(string $at, PlanItemInput $input, ?Uuid $table, ?TreatmentPlan $current, Violations $violations): ?PlanItem
    {
        $base = $input->id === null
            ? $this->fromCatalog($at, $input->procedureId, $table, $violations)
            : $this->fromPlan($at, $input->id, $current, $violations);

        if ($base === null) {
            $violations->collect("{$at}.description", static fn (): ?PlanText => $input->description === null ? null : PlanText::description($input->description));
            $violations->collect("{$at}.unit_price_cents", static fn (): ?UnitPrice => $input->unitPriceCents === null ? null : new UnitPrice($input->unitPriceCents));
            $violations->collect("{$at}.quantity", static fn (): ?Quantity => $input->quantity === null ? null : new Quantity($input->quantity));
            $violations->collectAll(static fn (): ToothSelection => self::place($at, $input));

            return null;
        }

        [$id, $procedure, $description, $price, $quantity] = $base;
        $text = $violations->collect("{$at}.description", static fn (): PlanText => PlanText::description($input->description ?? $description));
        $unit = $violations->collect("{$at}.unit_price_cents", static fn (): UnitPrice => new UnitPrice($input->unitPriceCents ?? $price));
        $amount = $violations->collect("{$at}.quantity", static fn (): Quantity => new Quantity($input->quantity ?? $quantity));
        $place = $violations->collectAll(static fn (): ToothSelection => self::place($at, $input));

        return $text instanceof PlanText && $unit instanceof UnitPrice && $amount instanceof Quantity && $place instanceof ToothSelection
            ? new PlanItem($id, $procedure, $text, $unit, $amount, $place)
            : null;
    }

    /**
     * @throws DomainException TOOTH_INVALID with the fields under the item
     */
    private static function place(string $at, PlanItemInput $input): ToothSelection
    {
        try {
            return ToothSelection::of($input->teeth, $input->region, $input->faces);
        } catch (DomainException $error) {
            throw DomainException::businessRule($error->errorCode, $error->getMessage(), ...array_map(static fn (Violation $v): Violation => $v->under($at), $error->violations));
        }
    }

    /**
     * @return array{0: Uuid, 1: Uuid, 2: string, 3: int, 4: int}|null
     */
    private function fromCatalog(string $at, ?string $procedureId, ?Uuid $table, Violations $violations): ?array
    {
        if ($procedureId === null) {
            $violations->add(new Violation('PLAN_ITEM_PROCEDURE_REQUIRED', 'Escolha o procedimento.', "{$at}.procedure_id"));

            return null;
        }

        $id = $violations->collect("{$at}.procedure_id", static fn (): Uuid => new Uuid($procedureId));

        if (! $id instanceof Uuid || ! $table instanceof Uuid) {
            return null;
        }

        $offered = $this->catalog->offeredProcedure($table, $id);

        if ($offered === null) {
            $violations->add(new Violation('PLAN_ITEM_PROCEDURE_INVALID', 'Este procedimento não está ativo ou não tem preço na tabela do plano.', "{$at}.procedure_id"));

            return null;
        }

        return [Uuid::generate($this->clock), $id, $offered['name'], $offered['price_cents'], 1];
    }

    /**
     * @return array{0: Uuid, 1: Uuid, 2: string, 3: int, 4: int}|null
     */
    private function fromPlan(string $at, string $itemId, ?TreatmentPlan $current, Violations $violations): ?array
    {
        foreach ($current?->items() ?? [] as $item) {
            if ($item->id->value === $itemId) {
                return [$item->id, $item->procedureId, $item->description->value, $item->unitPrice->amount->cents, $item->quantity->value];
            }
        }

        $violations->add(new Violation('PLAN_ITEM_NOT_FOUND', 'Este item não está mais no plano. Recarregue a página.', "{$at}.id"));

        return null;
    }
}
