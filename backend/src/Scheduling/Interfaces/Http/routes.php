<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaBlocksController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentNoteController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentReminderController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentStatusController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ChangeWorkingHoursController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\CreateAgendaBlockController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemoveAgendaBlockController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RescheduleAppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ScheduleAppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\WorkingHoursController;

/*
 * Routes of Scheduling, under /api/v1 and the "api" group (ADR-0002 §2), loaded
 * by SchedulingServiceProvider. The clinic is always the one of the logged-in user.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('agendas/{professional}/working-hours', WorkingHoursController::class);
    Route::put('agendas/{professional}/working-hours', ChangeWorkingHoursController::class);
    Route::get('agendas/{professional}/blocks', AgendaBlocksController::class);
    Route::post('agendas/{professional}/blocks', CreateAgendaBlockController::class);
    Route::delete('agenda-blocks/{block}', RemoveAgendaBlockController::class);
    Route::post('agendas/{professional}/appointments', ScheduleAppointmentController::class);
    Route::get('appointments/{appointment}', AppointmentController::class);
    Route::put('appointments/{appointment}/time', RescheduleAppointmentController::class);
    Route::put('appointments/{appointment}/status', AppointmentStatusController::class);
    Route::put('appointments/{appointment}/reminder', AppointmentReminderController::class);
    Route::put('appointments/{appointment}/note', AppointmentNoteController::class);
});
