<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\BlockedPlateResource;
use App\Models\AuditLog;
use App\Models\BlockedPlate;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Services\BlockedPlateService;
use App\Services\PlateNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** İstenmeyen plakalar: listeyi yönetici yönetir, kapıdaki personel yalnızca gelen plakayı sorgular. */
class BlockedPlateController extends Controller
{
    private const PLATE_MESSAGE = 'Geçerli bir Türkiye plakası girin (örnek: 34 ABC 123).';

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:12']]);
        $search = PlateNormalizer::normalize($data['q'] ?? '');

        return BlockedPlateResource::collection(
            BlockedPlate::with(['createdBy:id,name', 'lastSeenLot:id,name'])
                ->when($search !== '', fn ($query) => $query->where('plate', 'like', addcslashes($search, '%_\\').'%'))
                ->orderByDesc('id')
                ->paginate(50)
        );
    }

    /** Yanıttaki "open" alanı, plakanın süren işlemlerini bildirir; hiçbiri kendiliğinden iptal edilmez. */
    public function store(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'plate' => [
                'required', 'string', 'regex:'.PlateNormalizer::PATTERN,
                Rule::unique('blocked_plates')->where('business_id', $businessId),
            ],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ], [
            'plate.required' => 'Plakayı girin.',
            'plate.regex' => self::PLATE_MESSAGE,
            'plate.unique' => 'Bu plaka zaten listede.',
            'reason.required' => 'Nedenini yazın.',
            'reason.min' => 'Neden en az 3 karakter olmalı.',
        ]);

        $blocked = DB::transaction(function () use ($request, $data, $businessId) {
            $model = new BlockedPlate;
            $model->forceFill([
                'business_id' => $businessId,
                'plate' => $data['plate'],
                'reason' => trim($data['reason']),
                'created_by_id' => $request->user()->id,
            ])->save();

            AuditLog::record('blocked_plate.created', $model, ['plate' => $model->plate], $businessId);

            return $model;
        });

        return (new BlockedPlateResource($blocked->load('createdBy:id,name')))
            ->additional(['open' => $this->openRecords($data['plate'])])
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(int $blockedPlate): JsonResponse
    {
        $model = BlockedPlate::findOrFail($blockedPlate);

        DB::transaction(function () use ($model) {
            AuditLog::record('blocked_plate.deleted', $model, ['plate' => $model->plate], $model->business_id);
            $model->delete();
        });

        return response()->json(null, 204);
    }

    /** Giriş kapısı için: plaka listedeyse nedeni, değilse data: null. */
    public function lookup(Request $request, ParkingLot $parkingLot, BlockedPlateService $plates): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::VehicleEntryExit),
            403,
            'Araç giriş-çıkış yetkiniz yok.'
        );

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'plate' => ['required', 'string', 'regex:'.PlateNormalizer::PATTERN],
        ], ['plate.regex' => self::PLATE_MESSAGE]);

        $blocked = $plates->find($parkingLot->business_id, $data['plate']);

        // İçerideki aracın çıkışı için yapılan sorgu yeni bir geliş değildir.
        if ($blocked !== null && ! $this->isInside($data['plate'])) {
            $plates->seen($blocked, $parkingLot);
        }

        return response()->json(['data' => $blocked === null ? null : ['reason' => $blocked->reason]]);
    }

    /** @return array{inside: bool, reservations: int, subscriptions: int} */
    private function openRecords(string $plate): array
    {
        return [
            'inside' => $this->isInside($plate),
            'reservations' => Reservation::where('plate', $plate)
                ->where('status', ReservationStatus::Confirmed->value)
                ->where('ends_at', '>', now())
                ->count(),
            'subscriptions' => Subscription::where('plate', $plate)
                ->whereNull('cancelled_at')
                ->where('ends_at', '>', now())
                ->count(),
        ];
    }

    private function isInside(string $plate): bool
    {
        return ParkingSession::where('active_plate', $plate)->exists();
    }
}
