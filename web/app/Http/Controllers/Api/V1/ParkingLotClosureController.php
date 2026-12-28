<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LotClosureResource;
use App\Http\Resources\ReservationResource;
use App\Models\AuditLog;
use App\Models\LotClosure;
use App\Models\ParkingLot;
use App\Services\ReservationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Otoparkin gecici kapanisi (tek bir park yerinin hizmet disi birakilmasindan ayri bir islem).
 * Mevcut rezervasyonlar ASLA sessizce silinmez veya otomatik iptal edilmez.
 */
class ParkingLotClosureController extends Controller
{
    private const LISTED_CONFLICTS = 200;

    public function __construct(private ReservationService $reservations) {}

    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeAdmin($request, $parkingLot);

        $data = $request->validate([
            'scope' => ['sometimes', Rule::in(['upcoming', 'all'])],
        ]);

        $query = LotClosure::where('parking_lot_id', $parkingLot->id)
            ->with('createdBy:id,name')
            ->orderByDesc('starts_at');

        if (($data['scope'] ?? 'upcoming') === 'upcoming') {
            $query->whereNull('cancelled_at')->where('ends_at', '>', now());
        }

        return LotClosureResource::collection($query->paginate(50));
    }

    public function store(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeAdmin($request, $parkingLot);

        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
            'acknowledge_conflicts' => ['sometimes', 'boolean'],
        ]);

        [$start, $end] = ReservationService::parseInterval($data);

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['ends_at' => ['Bitis zamani baslangictan sonra olmali.']]);
        }

        if ($end->lte(now())) {
            throw ValidationException::withMessages(['ends_at' => ['Kapanis bitis zamani gecmiste olamaz.']]);
        }

        $acknowledged = (bool) ($data['acknowledge_conflicts'] ?? false);
        $user = $request->user();

        [$closure, $affected, $affectedCount] = DB::transaction(
            function () use ($request, $parkingLot, $start, $end, $data, $acknowledged, $user) {
                // Es zamanli hold'larla yarismamak icin otopark satiri kilitlenir.
                ParkingLot::withoutGlobalScopes()->whereKey($parkingLot->id)->lockForUpdate()->first();

                $query = $this->conflicts($parkingLot, $start, $end);
                $affectedCount = (clone $query)->count();
                $affected = $query->with(['parkingSpot', 'user'])->orderBy('starts_at')->limit(self::LISTED_CONFLICTS)->get();

                if ($affectedCount > 0 && ! $acknowledged) {
                    throw new HttpResponseException(response()->json([
                        'message' => 'Bu kapanis mevcut rezervasyonlarla cakisiyor. Kapanis olusturulursa bu rezervasyonlar '
                            .'otomatik iptal edilmez; ayrica ilgilenmeniz gerekir. Devam etmek icin acknowledge_conflicts gonderin.',
                        'code' => 'closure_conflicts',
                        'affected_count' => $affectedCount,
                        'affected_reservations' => ReservationResource::collection($affected)->resolve($request),
                    ], 409));
                }

                $closure = new LotClosure;
                $closure->forceFill([
                    'business_id' => $parkingLot->business_id,
                    'parking_lot_id' => $parkingLot->id,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'reason' => $data['reason'] ?? null,
                    'created_by_id' => $user->id,
                ])->save();

                AuditLog::record('lot_closure.created', $closure, [
                    'starts_at' => $start->toIso8601String(),
                    'ends_at' => $end->toIso8601String(),
                    'reason' => $data['reason'] ?? null,
                    'affected_reservations' => $affectedCount,
                    'acknowledged_conflicts' => $acknowledged && $affectedCount > 0,
                ], $parkingLot->business_id);

                return [$closure, $affected, $affectedCount];
            }
        );

        $resource = new LotClosureResource($closure->load('createdBy:id,name'));

        if ($affectedCount > 0) {
            $resource->additional([
                'affected_count' => $affectedCount,
                'affected_reservations' => ReservationResource::collection($affected)->resolve($request),
            ]);
        }

        return $resource->response()->setStatusCode(201);
    }

    /** Kayit silinmez; iptal edilmis olarak saklanir. Zaten iptal edilmisse ayni kayit doner. */
    public function destroy(Request $request, ParkingLot $parkingLot, int $closure): LotClosureResource
    {
        $this->authorizeAdmin($request, $parkingLot);

        $model = LotClosure::where('parking_lot_id', $parkingLot->id)->findOrFail($closure);

        if ($model->cancelled_at === null) {
            abort_if($model->ends_at->lte(now()), 409, 'Sona ermis kapanis iptal edilemez.');

            $model->forceFill([
                'cancelled_at' => now(),
                'cancelled_by_id' => $request->user()->id,
            ])->save();

            AuditLog::record('lot_closure.cancelled', $model, [
                'starts_at' => $model->starts_at->toIso8601String(),
                'ends_at' => $model->ends_at->toIso8601String(),
            ], $parkingLot->business_id);
        }

        return new LotClosureResource($model->load('createdBy:id,name'));
    }

    private function conflicts(ParkingLot $parkingLot, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $this->reservations->overlapping(
            $this->reservations->blocking()->where('parking_lot_id', $parkingLot->id),
            $start,
            $end,
        );
    }

    private function authorizeAdmin(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot),
            403,
            'Bu islem icin yetkiniz yok.'
        );
    }
}
