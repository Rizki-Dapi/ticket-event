<?php

namespace App\Enums;

enum StatusTicketTypeEnum: string
{
    case ACTIVE = 'active';
    case MAINTENANCE = 'maintenance';
    case CANCELLED = 'cancelled';
}
