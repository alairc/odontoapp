<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Transactional outbox → queue (ADR-0001 §5). SKIP LOCKED makes overlapping runs safe.
Schedule::command('outbox:relay')->everyFiveSeconds();
