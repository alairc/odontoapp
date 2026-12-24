<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

/**
 * Colour of a professional's agenda: the six options of the legacy
 * (RN-IAM-016). The front-end maps each one to the design tokens.
 */
enum AgendaColor: string
{
    case DarkGreen = 'dark_green';
    case Gray = 'gray';
    case Green = 'green';
    case Blue = 'blue';
    case Yellow = 'yellow';
    case Red = 'red';
}
