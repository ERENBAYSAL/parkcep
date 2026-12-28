<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReservationMode;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Http\Resources\ReservationResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Reservation;
use App\Services\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParkingLotReservationController extends Controller
{
    private const LISTED = ['confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'];

    /** Yonetici ve atanmis personel: otoparkin rezervasyonlari (kilitler gosterilmez). */
    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        abort_unless($request->user()->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::LISTED)],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $query = Reservation::where('parking_lot_id', $parkingLot->id)
            ->whereNotIn('status', [ReservationStatus::Held->value, ReservationStatus::Expired->value])
            ->with(['parkingSpot', 'user'])
            ->orderByDesc('starts_at');

        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (isset($data['date_from'])) {
            $query->where('ends_at', '>=', Carbon::parse($data['date_from'])->startOfDay());
        }

        if (isset($data['date_to'])) {
            $query->where('starts_at', '<=', Carbon::parse($data['date_to'])->endOfDay());
        }

        return ReservationResource::collection($query->paginate(50));
    }

    /** Yalnizca isletme yoneticisi. Mevcut rezervasyonlari etkilemez; yeni rezervasyonlara uygulanir. */
    public function updateSettings(Request $request, ParkingLot $parkingLot): ParkingLotResource
    {
        abort_unless($request->user()->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        $data = $request->validate([
            'reservation_mode' => ['sometimes', Rule::enum(ReservationMode::class)],
            'min_duration_minutes' => ['sometimes', 'integer', 'min:15', 'max:1440'],
            'max_duration_minutes' => ['sometimes', 'integer', 'min:15', 'max:10080'],
            'fixed_durations' => ['sometimes', 'array', 'min:1', 'max:10'],
            'fixed_durations.*' => ['integer', 'min:15', 'max:10080', 'distinct'],
            'grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'cancellation_cutoff_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'max_advance_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ]);

        if (isset($data['fixed_durations'])) {
            $durations = array_map('intval', $data['fixed_durations']);
            sort($durations);
            $data['fixed_durations'] = array_values($durations);
        }

        $before = $parkingLot->only(array_keys($data));

        // Etkin degerler uzerinden capraz kontrol: istek tek bir alani degistirse bile tutarlilik korunur.
        $parkingLot->forceFill($data);

        if ($parkingLot->min_duration_minutes > $parkingLot->max_duration_minutes) {
            throw ValidationException::withMessages([
                'max_duration_minutes' => ['En fazla sure, en az sureden kucuk olamaz.'],
            ]);
        }

        if ($parkingLot->reservation_mode === ReservationMode::Fixed && empty($parkingLot->fixed_durations)) {
            throw ValidationException::withMessages([
                'fixed_durations' => ['Sabit sure modunda en az bir sure secenegi tanimlanmali.'],
            ]);
        }

        $parkingLot->save();

        $after = $parkingLot->only(array_keys($data));

        if ($before != $after) {
            AuditLog::record('parking_lot.reservation_settings_updated', $parkingLot, [
                'before' => $before,
                'after' => $after,
            ]);
        }

        return new ParkingLotResource($parkingLot);
    }

    /**
     * Isletme yoneticisi iptali (gerekce zorunlu). Kapanis veya hizmet disi cakismalarini
     * cozmek icindir; musteri iptal siniri uygulanmaz.
     */
    public function cancel(
        Request $request,
        ParkingLot $parkingLot,
        int $reservation,
        ReservationService $reservations,
    ): ReservationResource {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $model = Reservation::where('parking_lot_id', $parkingLot->id)->findOrFail($reservation);

        $cancelled = $reservations->cancelByBusiness($user, $model, $data['reason']);

        return new ReservationResource($cancelled->load(['parkingSpot', 'user']));
    }
}
