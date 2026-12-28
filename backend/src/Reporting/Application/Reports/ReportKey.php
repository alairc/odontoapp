<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

/** The reports of the clinic, as the audit names them (RN-REL-020 to RN-REL-025). */
enum ReportKey: string
{
    case Overdue = 'overdue';
    case Payments = 'payments';
    case Birthdays = 'birthdays';
    case PatientsToReturn = 'patients_to_return';
    case AttendedPatients = 'attended_patients';
}
