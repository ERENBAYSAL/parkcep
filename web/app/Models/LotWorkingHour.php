<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/** Otoparkin bir gununun calisma saati. Yalnizca WorkingHoursService ve ayar ucu kullanir. */
class LotWorkingHour extends Model
{
    use BelongsToBusiness;

    protected $table = 'lot_working_hours';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'opens_minute' => 'integer',
            'closes_minute' => 'integer',
        ];
    }
}
