<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts;

/**
 * The permissions Scheduling owns (PRD-001 §2.3, area Agenda), as plain data,
 * like Patients\Contracts\Permissions (T-140). Seeing the agendas has no key:
 * every user of the clinic sees them (RN-AGE-048, D-062).
 */
final class Permissions
{
    public const string SCHEDULE_MANAGE = 'schedule.manage';

    public const string SCHEDULE_CONFIGURE = 'schedule.configure';

    /**
     * Key, area shown on screen and description, in the order of the screen.
     *
     * @return list<array{key: string, area: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => self::SCHEDULE_MANAGE, 'area' => 'Agenda', 'description' => 'Agendar, remarcar, mudar status e observação em qualquer agenda'],
            ['key' => self::SCHEDULE_CONFIGURE, 'area' => 'Agenda', 'description' => 'Grade de horários, bloqueios e feriados da clínica'],
        ];
    }
}
