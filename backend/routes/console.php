<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;
use OdontoApp\Notifications\Infrastructure\Delivery\SendDueEmails;

// Transactional outbox → queue (ADR-0001 §5). SKIP LOCKED makes overlapping runs safe.
Schedule::command('outbox:relay')->everyFiveSeconds();

// E-mail notices: the ones due go out from the notifications queue; old records are deleted (ADR-0012).
Schedule::job(new SendDueEmails)->everyTenSeconds();
Schedule::command('notifications:purge')->dailyAt('06:00');

// Invoices: every hour, since the day starts at different times in the time zones of the clinics (RN-ASS-050).
Schedule::command('subscriptions:issue-invoices')->hourlyAt(5)->withoutOverlapping(30);

// Sign-ups of the site: 30 days in analysis, 7 without a confirmed e-mail, 90 after a refusal (RN-ASS-021, 032 and 033).
Schedule::command('subscriptions:review-signups')->dailyAt('06:15');

// End of the trial, grace and block: only the notices; the access comes from the dates (RN-ASS-042, RN-ASS-060, RN-ASS-061).
Schedule::command('subscriptions:check-accounts')->hourlyAt(15)->withoutOverlapping(30);

// The use of each account for the backoffice, once a day, in the small hours of Brasília (RN-BKO-021).
Schedule::command('subscriptions:count-usage')->dailyAt('06:30')->withoutOverlapping(60);
