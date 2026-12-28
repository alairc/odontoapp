<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain;

/** The reports of the clinic, as the audit and the saved filters name them (RN-REL-020 to RN-REL-026). */
enum ReportKey: string
{
    case Overdue = 'overdue';
    case Payments = 'payments';
    case Birthdays = 'birthdays';
    case PatientsToReturn = 'patients_to_return';
    case AttendedPatients = 'attended_patients';

    public function title(): string
    {
        return match ($this) {
            self::Overdue => 'Inadimplentes',
            self::Payments => 'Recebimentos por período',
            self::Birthdays => 'Aniversariantes',
            self::PatientsToReturn => 'Pacientes para retorno',
            self::AttendedPatients => 'Pacientes atendidos',
        };
    }

    /** The name an exported file is downloaded with, before the date. */
    public function fileName(): string
    {
        return match ($this) {
            self::Overdue => 'inadimplentes',
            self::Payments => 'recebimentos',
            self::Birthdays => 'aniversariantes',
            self::PatientsToReturn => 'pacientes-para-retorno',
            self::AttendedPatients => 'pacientes-atendidos',
        };
    }
}
