<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Held = 'held';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Expired = 'expired';
}
