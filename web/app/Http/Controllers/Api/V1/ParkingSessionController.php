<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingSessionResource;
use App\Http\Resources\ParkingSpotResource;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Services\HandoverService;
use App\Services\ParkingSessionService;
use App\Services\PlateNormalizer;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Arac giris-cikis. Giris/cikis/ucret hesabi: "vehicle_entry_exit" izni (yonetici icin dogal).
 * Goruntuleme: giris-cikis veya odeme izni. Hepsi icin personelin otoparka atanmis olmasi gerekir.
 */
class ParkingSessionController extends Controller
{
    public function __construct(private ParkingSessionService $sessions) {}

    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeRead($request, $parkingLot);

        if ($request->filled('plate')) {
            $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);
        }

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'completed'])],
            'plate' => ['sometimes', 'nullable', 'string', 'regex:'.PlateNormalizer::PATTERN],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = ParkingSession::where('parking_lot_id', $parkingLot->id)
            ->with(['parkingSpot', 'payments'])
            // Tamamlananlarda en son cikan, digerlerinde en son giren ustte.
            ->when(($data['status'] ?? null) === 'completed', fn ($query) => $query->orderByDesc('exit_at'))
            ->orderByDesc('entry_at')
            ->orderByDesc('id');

        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (! empty($data['plate'])) {
            $query->where('plate', $data['plate']);
        }

        return ParkingSessionResource::collection($query->paginate((int) ($data['per_page'] ?? 50)));
    }

    public function show(Request $request, ParkingLot $parkingLot, int $session): ParkingSessionResource
    {
        $this->authorizeRead($request, $parkingLot);

        return new ParkingSessionResource($this->findSession($parkingLot, $session));
    }

    /**
     * Rezervasyonsuz giris icin su an secilebilecek yerler.
     * ?subscriber=1: rezervasyonsuz kabul kapali olsa bile abone girisi icin aday yerler.
     */
    public function walkInSpots(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeOperate($request, $parkingLot);

        $forSubscribers = $request->boolean('subscriber');

        return response()->json([
            'parking_lot_id' => $parkingLot->id,
            'allow_walk_ins' => (bool) $parkingLot->allow_walk_ins,
            'for_subscribers' => $forSubscribers,
            'buffer_minutes' => ParkingSessionService::WALK_IN_BUFFER_MINUTES,
            'spots' => ParkingSpotResource::collection(
                $this->sessions->walkInSpots($parkingLot, $forSubscribers)
            )->resolve($request),
        ]);
    }

    /**
     * Giris bicimleri:
     *  - "code" (QR): rezervasyonlu giris.
     *  - "reservation_id" + "id_checked": musteri QR gosteremiyorsa rezervasyonlu giris (denetim kaydina yazilir).
     *  - "spot_id": rezervasyonsuz giris; plakanin gecerli aboneligi varsa abone girisi olarak islenir.
     *  - yalniz "plate": abone girisi (sabit yer aboneliginde atanmis yere); aboneligi yoksa 422.
     * "code", "reservation_id" ve "spot_id" birlikte gonderilemez.
     */
    public function enter(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeOperate($request, $parkingLot);

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'plate' => ['required', 'string', 'regex:'.PlateNormalizer::PATTERN],
            'code' => ['nullable', 'string', 'max:100'],
            'spot_id' => ['nullable', 'integer'],
            'reservation_id' => ['nullable', 'integer'],
            'id_checked' => ['exclude_without:reservation_id', 'accepted'],
            // Plakadaki rezervasyon gelen kisiye ait degil: arac rezervasyonsuz alinir.
            'reservation_disowned' => ['nullable', 'boolean'],
            // Araç ve aracı bırakan kişi her girişte kayda geçer.
            'vehicle_brand' => ['required', 'string', 'max:60'],
            'vehicle_model' => ['required', 'string', 'max:60'],
            'vehicle_color' => ['required', 'string', 'max:40'],
            'drop_off_name' => ['required', 'string', 'max:120'],
            'drop_off_phone' => ['required', 'string', 'max:20', Phone::RULE],
        ], [
            'id_checked.accepted' => 'QR kodu olmadan giris icin musterinin kimligini kontrol ettiginizi isaretleyin.',
            'vehicle_brand.required' => 'Marka seçin.',
            'vehicle_model.required' => 'Model seçin.',
            'vehicle_color.required' => 'Renk seçin.',
            'drop_off_name.required' => 'Aracı bırakan kişinin adını girin.',
            'drop_off_phone.required' => 'Telefon numarasını girin.',
            'drop_off_phone.regex' => Phone::MESSAGE,
            'plate.regex' => 'Gecerli bir Turkiye plakasi girin (ornek: 34 ABC 123).',
        ]);

        $code = trim((string) ($data['code'] ?? ''));
        $spotId = isset($data['spot_id']) ? (int) $data['spot_id'] : null;

        $reservationId = isset($data['reservation_id']) ? (int) $data['reservation_id'] : null;

        if (count(array_filter([$code !== '', $spotId !== null, $reservationId !== null])) > 1) {
            throw ValidationException::withMessages([
                'code' => ['QR kod, rezervasyon ve park yeri ayni anda gonderilemez.'],
            ]);
        }

        $user = $request->user();

        // Arac ve birakan kisi bilgileri giris ile ayni islemde yazilir; teslim guvenligi aciksa teslim kodu uretilir
        // (duz metin yalnizca bu yanittadir).
        $pickupCode = null;
        $record = function (ParkingSession $opened) use ($parkingLot, $data, &$pickupCode): void {
            $pickupCode = app(HandoverService::class)->recordEntry($opened, $parkingLot, $data);
        };

        $session = $code !== '' || $reservationId !== null
            ? $this->sessions->enterWithReservation($user, $parkingLot, $code, $data['plate'], $reservationId, $record)
            : $this->sessions->enterWalkIn($user, $parkingLot, $spotId, $data['plate'], $record, (bool) ($data['reservation_disowned'] ?? false));

        return (new ParkingSessionResource($session->load(['parkingSpot', 'payments'])))
            ->additional(['pickup_code' => $pickupCode])
            ->response()
            ->setStatusCode(201);
    }

    /** Cikis ucretini hesaplar ve kisa sure kilitler; odeme bu tutar uzerinden alinir. */
    public function checkout(Request $request, ParkingLot $parkingLot, int $session): ParkingSessionResource
    {
        $this->authorizeOperate($request, $parkingLot);

        $model = $this->findSession($parkingLot, $session);

        return new ParkingSessionResource(
            $this->sessions->checkout($request->user(), $model)->load(['parkingSpot', 'payments'])
        );
    }

    public function leave(Request $request, ParkingLot $parkingLot, int $session): ParkingSessionResource
    {
        $this->authorizeOperate($request, $parkingLot);

        $model = $this->findSession($parkingLot, $session);

        $input = $request->validate([
            'pickup_code' => ['nullable', 'string', 'max:12'],
            'pickup_name' => ['nullable', 'string', 'max:120'],
            'pickup_phone' => ['nullable', 'string', 'max:20', Phone::RULE],
            'pickup_relation' => ['nullable', 'string', 'max:60'],
            'exception_reason' => ['nullable', 'string', 'min:5', 'max:255'],
            'id_checked' => ['nullable', 'boolean'],
            'authorized_pickup_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'pickup_phone.regex' => Phone::MESSAGE,
        ]);

        // Teslim kurali cikistan ONCE dogrulanir; teslim bilgisi cikisla ayni islemde kaydedilir.
        $handover = app(HandoverService::class);
        $plan = $handover->verifyExit($parkingLot, $model, $input);

        $exited = $this->sessions->exitVehicle(
            $request->user(),
            $model,
            fn (ParkingSession $closed) => $handover->recordExit($closed, $plan, $request->user()),
        );

        return new ParkingSessionResource($exited->load(['parkingSpot', 'payments']));
    }

    /** Yalnizca bu otoparka ait islem; digerleri (baska isletme dahil) 404. */
    private function findSession(ParkingLot $parkingLot, int $id): ParkingSession
    {
        return ParkingSession::where('parking_lot_id', $parkingLot->id)
            ->with(['parkingSpot', 'payments'])
            ->findOrFail($id);
    }

    private function authorizeRead(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot)
                && ($user->hasStaffPermission(StaffPermission::VehicleEntryExit)
                    || $user->hasStaffPermission(StaffPermission::RecordPayment)),
            403,
            'Bu otoparkin park islemlerini gorme yetkiniz yok.'
        );
    }

    private function authorizeOperate(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::VehicleEntryExit),
            403,
            'Arac giris-cikis yetkiniz yok.'
        );
    }
}
