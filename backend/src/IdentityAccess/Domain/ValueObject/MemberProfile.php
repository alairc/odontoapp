<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use OdontoApp\IdentityAccess\Domain\AgendaColor;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\PersonName;

/**
 * Who a member of the clinic is (RN-IAM-013, RN-IAM-016): full name, kind and,
 * for a professional, the agenda colour (required) and the CRO (optional).
 * A collaborator has neither.
 */
final readonly class MemberProfile
{
    private function __construct(
        public PersonName $name,
        public UserKind $kind,
        public ?AgendaColor $agendaColor,
        public ?Cro $cro,
    ) {}

    /**
     * Reports every broken field at once (RN-GER-008), named name, kind,
     * agenda_color, cro_number and cro_state.
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public static function fromInput(string $name, string $kind, ?string $agendaColor = null, ?string $croNumber = null, ?string $croState = null): self
    {
        $violations = new Violations;

        $parsedName = $violations->collect('name', static fn (): PersonName => new PersonName($name));

        $parsedKind = $violations->collect('kind', static fn (): UserKind => UserKind::tryFrom($kind)
            ?? throw DomainException::businessRule('USER_KIND_INVALID', 'Escolha Profissional ou Colaborador.'));

        $agendaColor = trim((string) $agendaColor);
        $color = $agendaColor === '' ? null : AgendaColor::tryFrom($agendaColor);
        if ($agendaColor !== '' && $color === null) {
            $violations->add(new Violation('AGENDA_COLOR_INVALID', 'Cor de agenda inválida.', 'agenda_color'));
        }

        $cro = $violations->collectAll(static fn (): ?Cro => Cro::fromInput($croNumber, $croState));

        if ($parsedKind === UserKind::Professional && $agendaColor === '') {
            $violations->add(new Violation('AGENDA_COLOR_REQUIRED', 'Escolha a cor da agenda do profissional.', 'agenda_color'));
        }

        if ($parsedKind === UserKind::Collaborator) {
            if ($agendaColor !== '') {
                $violations->add(self::professionalOnly('agenda_color'));
            }

            if (trim((string) $croNumber) !== '' || trim((string) $croState) !== '') {
                $violations->add(self::professionalOnly('cro_number'));
            }
        }

        $violations->throwIfAny();

        /** @var PersonName $parsedName */
        return new self($parsedName, UserKind::from($kind), $color, $cro);
    }

    private static function professionalOnly(string $field): Violation
    {
        return new Violation('PROFESSIONAL_ONLY', 'Só profissionais têm cor de agenda e CRO.', $field);
    }
}
