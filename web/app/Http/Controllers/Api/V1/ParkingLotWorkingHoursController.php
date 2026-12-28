<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Http\Resources\ReservationResource;
use App\Models\AuditLog;
use App\Models\LotWorkingHour;
use App\Models\ParkingLot;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Services\WorkingHoursService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Otopark calisma saatleri (yalnizca isletme yoneticisi).
 * Yeni saatlerle cakisan gelecek rezervasyonlar varsa degisiklik onay ister; onaylansa bile rezervasyonlar iptal edilmez.
 */
class ParkingLotWorkingHoursController extends Controller
{
    private const LISTED_CONFLICTS = 200;

    public function __construct(private WorkingHoursService $hours, private ReservationService $reservations) {}

    public function __invoke(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');

        $data = $request->validate([
            'mode' => ['required', Rule::in([WorkingHoursService::MODE_ALWAYS, WorkingHoursService::MODE_CUSTOM])],
            'days' => ['required_if:mode,custom', 'nullable', 'array'],
            'days.*.weekday' => ['required', 'integer', 'min:1', 'max:7', 'distinct'],
            'days.*.status' => ['required', Rule::in([WorkingHoursService::OPEN_24H, WorkingHoursService::HOURS, WorkingHoursService::CLOSED])],
            'days.*.opens_at' => ['nullable', 'date_format:H:i'],
            'days.*.closes_at' => ['nullable', 'date_format:H:i'],
            'acknowledge_conflicts' => ['sometimes', 'boolean'],
        ]);

        $schedule = $this->buildSchedule($data);
        $acknowledged = (bool) ($data['acknowledge_conflicts'] ?? false);

        $affectedCount = 0;
        $affected = collect();

        DB::transaction(function () use ($request, $parkingLot, $schedule, $acknowledged, &$affectedCount, &$affected) {
            // Rezervasyon olusturma, uzatma, kapanis ve abonelikle ayni kilit: otopark satiri.
            ParkingLot::withoutGlobalScopes()->whereKey($parkingLot->id)->lockForUpdate()->first();

            [$affectedCount, $affected] = $this->affected($parkingLot, $schedule);

            if ($affectedCount > 0 && ! $acknowledged) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Bu calisma saatleri mevcut rezervasyonlarla cakisiyor.',
                    'code' => 'hours_conflicts',
                    'affected_count' => $affectedCount,
                    'affected_reservations' => ReservationResource::collection($affected)->resolve($request),
                ], 409));
            }

            $before = $this->hours->scheduleFor($parkingLot)['mode'];

            LotWorkingHour::withoutGlobalScopes()->where('parking_lot_id', $parkingLot->id)->delete();

            if ($schedule['mode'] === WorkingHoursService::MODE_CUSTOM) {
                foreach ($schedule['days'] as $weekday => $day) {
                    LotWorkingHour::forceCreate([
                        'business_id' => $parkingLot->business_id,
                        'parking_lot_id' => $parkingLot->id,
                        'weekday' => $weekday,
                        'status' => $day['status'],
                        'opens_minute' => $day['opens'],
                        'closes_minute' => $day['closes'],
                    ]);
                }
            }

            $parkingLot->forceFill(['working_hours_mode' => $schedule['mode']])->save();

            AuditLog::record('parking_lot.working_hours_updated', $parkingLot, [
                'mode_before' => $before,
                'mode_after' => $schedule['mode'],
                'days' => collect($schedule['days'])->map(fn (array $d) => $d['status'] === WorkingHoursService::HOURS
                    ? WorkingHoursService::minutesToTime($d['opens']).'-'.WorkingHoursService::minutesToTime($d['closes'])
                    : $d['status'])->all(),
                'affected_reservations' => $affectedCount,
                'acknowledged_conflicts' => $acknowledged && $affectedCount > 0,
            ], $parkingLot->business_id, $request->user());
        });

        $response = (new ParkingLotResource($parkingLot->fresh()));

        if ($affectedCount > 0) {
            $response->additional([
                'affected_count' => $affectedCount,
                'affected_reservations' => ReservationResource::collection($affected)->resolve($request),
            ]);
        }

        return $response->response();
    }

    /** @return array{mode: string, days: array} */
    private function buildSchedule(array $data): array
    {
        if ($data['mode'] === WorkingHoursService::MODE_ALWAYS) {
            return WorkingHoursService::alwaysOpen();
        }

        $input = $data['days'] ?? [];

        if (count($input) !== 7) {
            throw ValidationException::withMessages(['days' => ['Haftanin yedi gunu de tanimlanmali.']]);
        }

        $days = [];
        $errors = [];

        foreach ($input as $index => $day) {
            $weekday = (int) $day['weekday'];
            $status = $day['status'];

            if ($status !== WorkingHoursService::HOURS) {
                $days[$weekday] = ['status' => $status, 'opens' => null, 'closes' => null];

                continue;
            }

            $opens = WorkingHoursService::timeToMinutes($day['opens_at'] ?? null);
            $closes = WorkingHoursService::timeToMinutes($day['closes_at'] ?? null);

            if ($opens === null) {
                $errors["days.{$index}.opens_at"] = ['Acilis saatini girin.'];

                continue;
            }

            if ($closes === null) {
                $errors["days.{$index}.closes_at"] = ['Kapanis saatini girin.'];

                continue;
            }

            // 00:00 kapanis = gece yarisi. 00:00-00:00 anlamsizdir; "24 saat acik" secilmelidir.
            if ($closes === 0) {
                $closes = 1440;
            }

            if ($opens === 0 && $closes === 1440) {
                $errors["days.{$index}.closes_at"] = ['Tum gun acik icin "24 saat acik" secin.'];

                continue;
            }

            if ($closes <= $opens) {
                $errors["days.{$index}.closes_at"] = [
                    'Kapanis saati acilistan sonra olmali. Gece yarisini gecen calisma icin ertesi gunu ayrica tanimlayin '
                    .'(ornegin bugun 18:00-00:00, yarin 00:00-06:00).',
                ];

                continue;
            }

            $days[$weekday] = ['status' => WorkingHoursService::HOURS, 'opens' => $opens, 'closes' => $closes];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        ksort($days);

        $open = collect($days)->filter(fn (array $d) => $d['status'] !== WorkingHoursService::CLOSED);

        if ($open->isEmpty()) {
            throw ValidationException::withMessages([
                'days' => ['En az bir gun acik olmali. Otoparki tamamen kapatmak icin otopark durumunu pasif yapin.'],
            ]);
        }

        // Yedi gun de 24 saat acik, 7/24 ile ayni seydir.
        if ($open->count() === 7 && $open->every(fn (array $d) => $d['status'] === WorkingHoursService::OPEN_24H)) {
            return WorkingHoursService::alwaysOpen();
        }

        return ['mode' => WorkingHoursService::MODE_CUSTOM, 'days' => $days];
    }

    /**
     * Yeni saatlere sigmayan, henuz baslamamis onayli rezervasyonlar ve canli gecici kilitler.
     * Devam eden (arac icerideki) ve gecmis rezervasyonlar etkilenmez.
     *
     * @return array{0: int, 1: Collection}
     */
    private function affected(ParkingLot $lot, array $schedule): array
    {
        if ($schedule['mode'] !== WorkingHoursService::MODE_CUSTOM) {
            return [0, collect()];
        }

        $ids = [];

        $this->reservations->blocking()
            ->where('parking_lot_id', $lot->id)
            ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::Held->value])
            ->where('starts_at', '>', now())
            ->chunkById(500, function (Collection $rows) use (&$ids, $schedule) {
                foreach ($rows as $reservation) {
                    if (! $this->hours->isOpenDuring($schedule, $reservation->starts_at, $reservation->ends_at)) {
                        $ids[] = $reservation->id;
                    }
                }
            });

        $items = $ids === []
            ? collect()
            : Reservation::withoutGlobalScopes()
                ->whereIn('id', array_slice($ids, 0, self::LISTED_CONFLICTS))
                ->with(['parkingSpot', 'user'])
                ->orderBy('starts_at')
                ->get();

        return [count($ids), $items];
    }
}
