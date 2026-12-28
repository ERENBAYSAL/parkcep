<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TariffResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Tariff;
use App\Services\Pricing\FeeCalculator;
use App\Services\TariffService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tarifeler. Goruntuleme: yonetici ve atanmis personel. Olusturma: yalnizca isletme yoneticisi.
 * Tarifeler degistirilmez; her degisiklik yeni bir surumdur.
 */
class TariffController extends Controller
{
    private const MAX_RATE_KURUS = 1_000_000;

    private const MAX_SUBSCRIPTION_KURUS = 100_000_000;

    public function __construct(private TariffService $tariffs, private FeeCalculator $calculator) {}

    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeView($request, $parkingLot);

        $page = Tariff::where('parking_lot_id', $parkingLot->id)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(50);

        return TariffResource::collection($page)->additional([
            'current_tariff_id' => $this->tariffs->effectiveAt($parkingLot->id, now())?->id,
        ]);
    }

    public function current(Request $request, ParkingLot $parkingLot): JsonResponse|TariffResource
    {
        $this->authorizeView($request, $parkingLot);

        $tariff = $this->tariffs->effectiveAt($parkingLot->id, now());

        if ($tariff === null) {
            return response()->json(['message' => 'Bu otopark icin tanimli tarife yok.', 'code' => 'tariff_missing'], 404);
        }

        return new TariffResource($tariff);
    }

    public function store(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeAdmin($request, $parkingLot);

        $data = $request->validate([
            'pricing_model' => ['required', Rule::in(['hourly', 'daily'])],
            'hourly_rate_kurus' => [
                'required_if:pricing_model,hourly', 'prohibited_if:pricing_model,daily',
                'nullable', 'integer', 'min:0', 'max:'.self::MAX_RATE_KURUS,
            ],
            'daily_rate_kurus' => [
                'required_if:pricing_model,daily', 'prohibited_if:pricing_model,hourly',
                'nullable', 'integer', 'min:0', 'max:'.self::MAX_RATE_KURUS,
            ],
            'free_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            'daily_cap_kurus' => [
                'sometimes', 'prohibited_if:pricing_model,daily',
                'nullable', 'integer', 'min:0', 'max:'.self::MAX_RATE_KURUS,
            ],
            'subscription_prices' => ['sometimes', 'array'],
            'subscription_prices.daily_kurus' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_SUBSCRIPTION_KURUS],
            'subscription_prices.weekly_kurus' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_SUBSCRIPTION_KURUS],
            'subscription_prices.monthly_kurus' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_SUBSCRIPTION_KURUS],
            'effective_from' => ['sometimes', 'nullable', 'date'],
        ]);

        $effective = now();

        if (! empty($data['effective_from'])) {
            $effective = Carbon::parse($data['effective_from'])->setTimezone('UTC')->startOfMinute();

            if ($effective->lt(now()->startOfMinute())) {
                throw ValidationException::withMessages([
                    'effective_from' => ['Gecmise donuk tarife olusturulamaz.'],
                ]);
            }

            if ($effective->gt(now()->addDays(365))) {
                throw ValidationException::withMessages([
                    'effective_from' => ['Tarife en fazla 365 gun sonrasina planlanabilir.'],
                ]);
            }
        }

        $subscription = $data['subscription_prices'] ?? [];
        $user = $request->user();

        $tariff = DB::transaction(function () use ($data, $subscription, $effective, $parkingLot, $user) {
            $previous = $this->tariffs->effectiveAt($parkingLot->id, $effective);

            $tariff = new Tariff;
            $tariff->forceFill([
                'business_id' => $parkingLot->business_id,
                'parking_lot_id' => $parkingLot->id,
                'pricing_model' => $data['pricing_model'],
                'hourly_rate_kurus' => $data['hourly_rate_kurus'] ?? null,
                'daily_rate_kurus' => $data['daily_rate_kurus'] ?? null,
                'free_minutes' => $data['free_minutes'] ?? 0,
                'daily_cap_kurus' => $data['daily_cap_kurus'] ?? null,
                'subscription_daily_kurus' => $subscription['daily_kurus'] ?? null,
                'subscription_weekly_kurus' => $subscription['weekly_kurus'] ?? null,
                'subscription_monthly_kurus' => $subscription['monthly_kurus'] ?? null,
                'effective_from' => $effective,
                'created_by_id' => $user->id,
            ])->save();

            AuditLog::record('tariff.created', $tariff, [
                'parking_lot_id' => $parkingLot->id,
                'effective_from' => $effective->toIso8601String(),
                'previous_tariff_id' => $previous?->id,
                'terms' => $tariff->terms()->toArray(),
            ], $parkingLot->business_id);

            return $tariff;
        });

        return (new TariffResource($tariff))->response()->setStatusCode(201);
    }

    /** Guncel tarifeyle verilen sure icin ucret onizlemesi (kayit olusturmaz). */
    public function preview(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeView($request, $parkingLot);

        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
        ]);

        // Sorgu parametreleri metin olarak gelir; hesap ve yanit icin tam sayiya cevrilir.
        $minutes = (int) $data['duration_minutes'];

        $tariff = $this->tariffs->effectiveAt($parkingLot->id, now());

        if ($tariff === null) {
            return response()->json(['message' => 'Bu otopark icin tanimli tarife yok.', 'code' => 'tariff_missing'], 409);
        }

        $result = $this->calculator->calculate($tariff->terms(), $minutes * 60);

        return response()->json([
            'tariff_id' => $tariff->id,
            'duration_minutes' => $minutes,
            'fee_kurus' => $result['total_kurus'],
            'formatted' => Money::format($result['total_kurus']),
            'currency' => Money::CURRENCY,
            'breakdown' => $result,
        ]);
    }

    private function authorizeView(Request $request, ParkingLot $parkingLot): void
    {
        abort_unless($request->user()->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');
    }

    private function authorizeAdmin(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot),
            403,
            'Tarife duzenleme yetkiniz yok.'
        );
    }
}
