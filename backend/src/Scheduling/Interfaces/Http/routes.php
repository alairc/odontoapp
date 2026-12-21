<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AddWaitlistRequestController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaBlocksController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaDaysController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaPreferencesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendasSideBySideController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentNoteController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentReminderController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentStatusController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ChangeWorkingHoursController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ClinicHolidaysController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\CloseWaitlistRequestController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\CreateAgendaBlockController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\CreateClinicHolidayController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\EditWaitlistRequestController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\HolidaysController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\PreviewAppointmentSeriesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemoveAgendaBlockController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemoveClinicHolidayController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemovedProfessionalAppointmentsController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RescheduleAppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\SaveAgendaPreferencesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ScheduleAppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ScheduleAppointmentSeriesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\SearchAgendaController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\WaitlistController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\WaitlistMatchesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\WorkingHoursController;

/*
 * Routes of Scheduling, under /api/v1 and the "api" group (ADR-0002 §2), loaded
 * by SchedulingServiceProvider. The clinic is always the one of the logged-in user.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('agendas', AgendasSideBySideController::class);
    Route::get('agendas/{professional}/days', AgendaDaysController::class);
    Route::get('agendas/{professional}/appointments', SearchAgendaController::class);
    Route::get('removed-professional-appointments', RemovedProfessionalAppointmentsController::class);
    Route::get('agenda-preferences', AgendaPreferencesController::class);
    Route::put('agenda-preferences', SaveAgendaPreferencesController::class);
    Route::get('agendas/{professional}/working-hours', WorkingHoursController::class);
    Route::put('agendas/{professional}/working-hours', ChangeWorkingHoursController::class);
    Route::get('agendas/{professional}/blocks', AgendaBlocksController::class);
    Route::post('agendas/{professional}/blocks', CreateAgendaBlockController::class);
    Route::delete('agenda-blocks/{block}', RemoveAgendaBlockController::class);
    Route::get('holidays', HolidaysController::class);
    Route::get('clinic-holidays', ClinicHolidaysController::class);
    Route::post('clinic-holidays', CreateClinicHolidayController::class);
    Route::delete('clinic-holidays/{holiday}', RemoveClinicHolidayController::class);
    Route::post('agendas/{professional}/appointments', ScheduleAppointmentController::class);
    Route::post('agendas/{professional}/appointment-series/preview', PreviewAppointmentSeriesController::class);
    Route::post('agendas/{professional}/appointment-series', ScheduleAppointmentSeriesController::class);
    Route::get('appointments/{appointment}', AppointmentController::class);
    Route::put('appointments/{appointment}/time', RescheduleAppointmentController::class);
    Route::put('appointments/{appointment}/status', AppointmentStatusController::class);
    Route::put('appointments/{appointment}/reminder', AppointmentReminderController::class);
    Route::put('appointments/{appointment}/note', AppointmentNoteController::class);
    Route::get('waitlist', WaitlistController::class);
    Route::post('waitlist', AddWaitlistRequestController::class);
    Route::put('waitlist/{waitlistRequest}', EditWaitlistRequestController::class);
    Route::post('waitlist/{waitlistRequest}/close', CloseWaitlistRequestController::class);
    Route::get('agendas/{professional}/waitlist-matches', WaitlistMatchesController::class);
});
