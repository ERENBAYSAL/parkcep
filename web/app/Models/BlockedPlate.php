<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** İşletmenin istemediği plaka. Kurallar BlockedPlateService içindedir. */
class BlockedPlate extends Model
{
    use BelongsToBusiness;

    /** Hicbir alan mass-assignment ile atanmaz. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function lastSeenLot(): BelongsTo
    {
        return $this->belongsTo(ParkingLot::class, 'last_seen_lot_id');
    }
}
