<?php

namespace App\Enums;

enum ParkingSpotStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Occupied = 'occupied';
    case OutOfService = 'out_of_service';
}
