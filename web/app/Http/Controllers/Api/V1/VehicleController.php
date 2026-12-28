<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\Vehicle;
use App\Services\PlateNormalizer;
use App\Services\ReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    private const MAX_ACTIVE = 10;

    public function index(Request $request): AnonymousResourceCollection
    {
        return VehicleResource::collection(
            Vehicle::where('user_id', $request->user()->id)->orderBy('plate')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        // Plaka dogrulamadan once tek noktada normalize edilir.
        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'plate' => ['required', 'string', 'regex:'.PlateNormalizer::PATTERN],
            'brand' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:40'],
        ], [
            'plate.regex' => 'Gecerli bir Turkiye plakasi girin (ornek: 34 ABC 123).',
        ]);

        $existing = Vehicle::withTrashed()
            ->where('user_id', $user->id)
            ->where('plate', $data['plate'])
            ->first();

        if ($existing !== null && ! $existing->trashed()) {
            throw ValidationException::withMessages(['plate' => ['Bu plaka zaten kayitli.']]);
        }

        if (Vehicle::where('user_id', $user->id)->count() >= self::MAX_ACTIVE) {
            throw ValidationException::withMessages([
                'plate' => ['En fazla '.self::MAX_ACTIVE.' arac kaydedilebilir.'],
            ]);
        }

        try {
            $vehicle = DB::transaction(function () use ($existing, $data, $user) {
                // Daha once silinmis ayni plaka: yeni kopya acmak yerine eski kayit geri gelir.
                if ($existing !== null) {
                    $existing->restore();
                    $existing->fill(Arr::only($data, ['brand', 'model', 'color']))->save();

                    return $existing;
                }

                $vehicle = new Vehicle(Arr::only($data, ['brand', 'model', 'color']));
                $vehicle->forceFill(['user_id' => $user->id, 'plate' => $data['plate']])->save();

                return $vehicle;
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            throw ValidationException::withMessages(['plate' => ['Bu plaka zaten kayitli.']]);
        }

        AuditLog::record('vehicle.created', $vehicle);

        return (new VehicleResource($vehicle))->response()->setStatusCode(201);
    }

    /** Plaka degistirilemez; yalnizca marka ve model guncellenir. */
    public function update(Request $request, int $vehicle): VehicleResource
    {
        $model = $this->findOwned($request, $vehicle);

        $data = $request->validate([
            'brand' => ['sometimes', 'nullable', 'string', 'max:50'],
            'model' => ['sometimes', 'nullable', 'string', 'max:50'],
            'color' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        $model->fill($data)->save();

        return new VehicleResource($model);
    }

    public function destroy(Request $request, int $vehicle): JsonResponse|Response
    {
        $model = $this->findOwned($request, $vehicle);

        // Aktif veya gelecekteki rezervasyonu (ya da devam eden parki) olan arac silinemez.
        $hasActive = app(ReservationService::class)->blocking()
            ->where('vehicle_id', $model->id)
            ->where(fn ($query) => $query->where('ends_at', '>', now())->orWhere('status', 'in_progress'))
            ->exists();

        // Bitmemis, iptal edilmemis aboneligi olan arac da silinemez.
        $hasSubscription = Subscription::withoutGlobalScopes()
            ->where('vehicle_id', $model->id)
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', now())
            ->exists();

        if ($hasActive || $hasSubscription) {
            return response()->json([
                'message' => 'Aktif veya gelecekteki rezervasyonu ya da aboneligi olan arac silinemez.',
                'code' => 'vehicle_in_use',
            ], 409);
        }

        $model->delete();

        AuditLog::record('vehicle.deleted', $model);

        return response()->noContent();
    }

    /** Yalnizca oturumdaki musterinin kendi araci; digerleri 404. */
    private function findOwned(Request $request, int $id): Vehicle
    {
        return Vehicle::where('user_id', $request->user()->id)->findOrFail($id);
    }
}
