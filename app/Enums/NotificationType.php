<?php

namespace App\Enums;

enum NotificationType: string
{
    case ScheduleRegistered = 'schedule_registered';
    case EventCancelled = 'event_cancelled';
    case ScheduleUpdated = 'schedule_updated';
}
