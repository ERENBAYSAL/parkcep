<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Models\Concerns\BelongsToBusiness;
use App\Services\QrCodeService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    use BelongsToBusiness;

    /** Hicbir alan mass-assignment ile atanmaz; kayit yalnizca ReservationService uzerinden olusur. */
    protected $fillable = [];

    /** QR kodu yanlislikla serilestirilmesin. */
    protected $hidden = ['qr_token', 'qr_token_hash'];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'qr_token' => 'encrypted',
            'qr_used_at' => 'datetime',
            'no_show_at' => 'datetime',
        ];
    }

    public function parkingLot(): BelongsTo
    {
        return $this->belongsTo(ParkingLot::class);
    }

    public function parkingSpot(): BelongsTo
    {
        return $this->belongsTo(ParkingSpot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Silinmis arac olsa bile gecmis rezervasyonda plaka gorunur kalir. */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function cancellationDeadline(): ?CarbonInterface
    {
        $lot = $this->parkingLot;

        if ($lot === null) {
            return null;
        }

        return $this->starts_at->copy()->subMinutes($lot->cancellation_cutoff_minutes);
    }

    public function isCancellableByCustomer(): bool
    {
        if ($this->status === ReservationStatus::Held) {
            return true;
        }

        if ($this->status !== ReservationStatus::Confirmed) {
            return false;
        }

        $deadline = $this->cancellationDeadline();

        return $deadline !== null && now()->lte($deadline);
    }

    /** QR ile girisin acildigi an: baslangictan EARLY_ENTRY_MINUTES once. */
    public function qrValidFrom(): CarbonInterface
    {
        return $this->starts_at->copy()->subMinutes(QrCodeService::EARLY_ENTRY_MINUTES);
    }

    /** QR ile girisin kapandigi an: baslangic + tolerans (en fazla rezervasyon bitisi). */
    public function qrValidUntil(): ?CarbonInterface
    {
        $lot = $this->parkingLot;

        if ($lot === null) {
            return null;
        }

        $until = $this->starts_at->copy()->addMinutes($lot->grace_minutes);

        return $until->gt($this->ends_at) ? $this->ends_at->copy() : $until;
    }
}
