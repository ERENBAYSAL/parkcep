<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ParkingSpotStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingSpotResource;
use App\Http\Resources\ReservationResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Services\ReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParkingSpotController extends Controller
{
    private const MAX_BULK = 500;

    private const MAX_GRID = 200;

    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeView($request, $parkingLot);

        return ParkingSpotResource::collection($parkingLot->spots()->orderBy('code')->get());
    }

    /**
     * total_capacity: tum park yerleri. counts: durum bazli sayilar.
     * usable_capacity: hizmet verebilen kapasite (toplam - hizmet disi).
     */
    public function capacity(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeView($request, $parkingLot);

        $counts = [];
        foreach (ParkingSpotStatus::cases() as $status) {
            $counts[$status->value] = 0;
        }

        $parkingLot->spots()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->get()
            ->each(function ($row) use (&$counts) {
                $counts[$row->status->value] = (int) $row->total;
            });

        $total = array_sum($counts);

        return response()->json([
            'parking_lot_id' => $parkingLot->id,
            'total_capacity' => $total,
            'counts' => $counts,
            'usable_capacity' => $total - $counts[ParkingSpotStatus::OutOfService->value],
        ]);
    }

    public function store(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeEdit($request, $parkingLot);
        $this->normalize($request, 'code');

        $data = $request->validate($this->rules($request, $parkingLot, null) + [
            'code' => [
                'required', 'string', 'regex:/^[A-Z0-9-]{1,16}$/',
                Rule::unique('parking_spots', 'code')->where('parking_lot_id', $parkingLot->id),
            ],
        ]);

        $spot = new ParkingSpot(Arr::only($data, ['code', 'grid_row', 'grid_col']));
        $spot->forceFill([
            'business_id' => $parkingLot->business_id,
            'parking_lot_id' => $parkingLot->id,
        ])->save();

        AuditLog::record('parking_spot.created', $spot, ['code' => $spot->code]);

        return (new ParkingSpotResource($spot))->response()->setStatusCode(201);
    }

    public function bulk(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeEdit($request, $parkingLot);
        $this->normalize($request, 'prefix');

        $data = $request->validate([
            'prefix' => ['required', 'string', 'regex:/^[A-Z]{1,3}$/'],
            'from' => ['required', 'integer', 'min:1', 'max:9999'],
            'to' => ['required', 'integer', 'gte:from', 'max:9999'],
            'pad' => ['sometimes', 'integer', 'min:1', 'max:4'],
            'grid_row' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_GRID],
        ]);

        $count = $data['to'] - $data['from'] + 1;
        $pad = $data['pad'] ?? 2;
        $row = $data['grid_row'] ?? null;

        if ($count > self::MAX_BULK) {
            throw ValidationException::withMessages([
                'to' => ['Tek seferde en fazla '.self::MAX_BULK.' park yeri olusturulabilir.'],
            ]);
        }

        if ($row !== null && $count > self::MAX_GRID) {
            throw ValidationException::withMessages([
                'to' => ['Bir satira en fazla '.self::MAX_GRID.' park yeri yerlestirilebilir.'],
            ]);
        }

        $codes = [];
        for ($n = $data['from']; $n <= $data['to']; $n++) {
            $codes[] = $data['prefix'].str_pad((string) $n, $pad, '0', STR_PAD_LEFT);
        }

        $existing = $parkingLot->spots()->whereIn('code', $codes)->pluck('code');

        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'from' => ['Su kodlar zaten kullaniliyor: '.$existing->take(10)->implode(', ')],
            ]);
        }

        if ($row !== null
            && $parkingLot->spots()->where('grid_row', $row)->whereBetween('grid_col', [1, $count])->exists()) {
            throw ValidationException::withMessages([
                'grid_row' => ['Bu satirda istenen konumlarin bir kismi zaten dolu.'],
            ]);
        }

        $now = now();
        $rows = [];
        foreach ($codes as $i => $code) {
            $rows[] = [
                'business_id' => $parkingLot->business_id,
                'parking_lot_id' => $parkingLot->id,
                'code' => $code,
                'status' => ParkingSpotStatus::Available->value,
                'grid_row' => $row,
                'grid_col' => $row !== null ? $i + 1 : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        try {
            DB::transaction(function () use ($rows, $parkingLot, $codes, $count) {
                ParkingSpot::insert($rows);

                AuditLog::record('parking_spot.bulk_created', $parkingLot, [
                    'count' => $count,
                    'first' => $codes[0],
                    'last' => $codes[$count - 1],
                ]);
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            throw ValidationException::withMessages([
                'from' => ['Kodlar baska bir istekle cakisti, lutfen tekrar deneyin.'],
            ]);
        }

        return response()->json([
            'created' => $count,
            'first_code' => $codes[0],
            'last_code' => $codes[$count - 1],
        ], 201);
    }

    /**
     * Hizmet disina alirken aktif veya gelecekteki rezervasyon varsa yonetici uyarilir (409) ve
     * "acknowledge_conflicts" ile onaylamadan islem yapilmaz. Rezervasyonlar hicbir zaman otomatik iptal edilmez.
     */
    public function update(Request $request, ParkingLot $parkingLot, int $spot): ParkingSpotResource
    {
        $this->authorizeEdit($request, $parkingLot);
        $current = $this->findSpot($parkingLot, $spot);
        $this->normalize($request, 'code');

        $data = $request->validate($this->rules($request, $parkingLot, $current) + [
            'code' => [
                'sometimes', 'required', 'string', 'regex:/^[A-Z0-9-]{1,16}$/',
                Rule::unique('parking_spots', 'code')
                    ->where('parking_lot_id', $parkingLot->id)
                    ->ignore($current->id),
            ],
            'status' => ['sometimes', Rule::in([
                ParkingSpotStatus::Available->value,
                ParkingSpotStatus::OutOfService->value,
            ])],
            'acknowledge_conflicts' => ['sometimes', 'boolean'],
        ]);

        $acknowledged = (bool) ($data['acknowledge_conflicts'] ?? false);

        [$model, $affected] = DB::transaction(function () use ($request, $parkingLot, $spot, $data, $acknowledged) {
            // Hold ile ayni satir kilidi: es zamanli rezervasyonla sirali islenir.
            $model = $parkingLot->spots()->lockForUpdate()->findOrFail($spot);
            $affected = collect();

            if (array_key_exists('status', $data)) {
                // Rezerve/dolu durumlari yalnizca rezervasyon ve giris-cikis akislari yonetir.
                abort_unless(
                    in_array($model->status, [ParkingSpotStatus::Available, ParkingSpotStatus::OutOfService], true),
                    409,
                    'Park yeri su an rezerve veya dolu oldugu icin durumu elle degistirilemez.'
                );

                $from = $model->status->value;
                $to = ParkingSpotStatus::from($data['status']);

                if ($to === ParkingSpotStatus::OutOfService && $from !== $to->value) {
                    $affected = $this->affectedReservations($model);

                    if ($affected->isNotEmpty() && ! $acknowledged) {
                        throw new HttpResponseException(response()->json([
                            'message' => 'Bu park yerinin aktif veya gelecekteki rezervasyonlari var. Hizmet disi '
                                .'birakirsaniz bu rezervasyonlar otomatik iptal edilmez; ayrica ilgilenmeniz gerekir. '
                                .'Devam etmek icin acknowledge_conflicts gonderin.',
                            'code' => 'spot_has_reservations',
                            'affected_count' => $affected->count(),
                            'affected_reservations' => ReservationResource::collection($affected)->resolve($request),
                        ], 409));
                    }
                }

                $model->status = $to;

                if ($from !== $to->value) {
                    AuditLog::record('parking_spot.status_changed', $model, [
                        'code' => $model->code,
                        'from' => $from,
                        'to' => $to->value,
                        'affected_reservations' => $affected->pluck('id')->all(),
                    ]);
                }
            }

            $model->fill(Arr::only($data, ['code', 'grid_row', 'grid_col']))->save();

            $changed = array_values(array_diff(array_keys($model->getChanges()), ['updated_at', 'status']));
            if ($changed !== []) {
                AuditLog::record('parking_spot.updated', $model, ['code' => $model->code, 'fields' => $changed]);
            }

            return [$model, $affected];
        });

        $resource = new ParkingSpotResource($model);

        if ($affected->isNotEmpty()) {
            $resource->additional([
                'affected_count' => $affected->count(),
                'affected_reservations' => ReservationResource::collection($affected)->resolve($request),
            ]);
        }

        return $resource;
    }

    public function destroy(Request $request, ParkingLot $parkingLot, int $spot): JsonResponse|Response
    {
        $this->authorizeEdit($request, $parkingLot);
        $model = $this->findSpot($parkingLot, $spot);

        if (in_array($model->status, [ParkingSpotStatus::Reserved, ParkingSpotStatus::Occupied], true)) {
            return response()->json(['message' => 'Rezerve veya dolu park yeri silinemez.'], 409);
        }

        try {
            $model->delete();
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            return response()->json([
                'message' => 'Gecmisi olan park yeri silinemez; hizmet disi birakin.',
            ], 409);
        }

        AuditLog::record('parking_spot.deleted', $model, ['code' => $model->code]);

        return response()->noContent();
    }

    /** Bu yeri bloke eden, bitmemis (veya devam eden) rezervasyonlar. */
    private function affectedReservations(ParkingSpot $spot): Collection
    {
        return app(ReservationService::class)->blocking()
            ->where('parking_spot_id', $spot->id)
            ->where(fn ($query) => $query->where('ends_at', '>', now())->orWhere('status', 'in_progress'))
            ->with(['user', 'parkingSpot'])
            ->orderBy('starts_at')
            ->limit(200)
            ->get();
    }

    private function rules(Request $request, ParkingLot $parkingLot, ?ParkingSpot $spot): array
    {
        return [
            'grid_row' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_GRID, 'required_with:grid_col'],
            'grid_col' => [
                'nullable', 'integer', 'min:1', 'max:'.self::MAX_GRID, 'required_with:grid_row',
                Rule::unique('parking_spots', 'grid_col')
                    ->where(fn ($query) => $query
                        ->where('parking_lot_id', $parkingLot->id)
                        ->where('grid_row', $request->input('grid_row')))
                    ->ignore($spot?->id),
            ],
        ];
    }

    private function normalize(Request $request, string $field): void
    {
        if ($request->has($field)) {
            $request->merge([$field => Str::upper(trim((string) $request->input($field)))]);
        }
    }

    /** Yalnizca bu otoparka ait park yeri; digerleri (baska isletme dahil) 404. */
    private function findSpot(ParkingLot $parkingLot, int $id): ParkingSpot
    {
        return $parkingLot->spots()->findOrFail($id);
    }

    private function authorizeView(Request $request, ParkingLot $parkingLot): void
    {
        abort_unless($request->user()->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');
    }

    private function authorizeEdit(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::EditSpots),
            403,
            'Park yeri duzenleme yetkiniz yok.'
        );
    }
}
