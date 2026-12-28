<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\AuthorizedPickup;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PlateNormalizer;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Musterinin arac teslim yetkilileri. Musteri yalnizca kendi kayitlarini gorur ve iptal eder.
 * Yetkililer, aracin cikisinda personele gosterilir; teslim yine kimlik kontroluyle yapilir.
 */
class AuthorizedPickupController extends Controller
{
    private const MAX_ACTIVE = 10;

    public function index(Request $request): JsonResponse
    {
        $pickups = $this->active($request->user())->with('vehicle')->orderBy('name')->get();

        return response()->json(['data' => $pickups->map(fn (AuthorizedPickup $p) => $this->present($p))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', Phone::RULE],
            'relation' => ['nullable', 'string', 'max:60'],
            'vehicle_id' => ['nullable', 'integer'],
            'valid_until' => ['nullable', 'date', 'after:now'],
        ], [
            'phone.regex' => Phone::MESSAGE,
        ]);

        $vehicleId = $data['vehicle_id'] ?? null;

        if ($vehicleId !== null && ! Vehicle::where('user_id', $user->id)->whereKey($vehicleId)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => ['Arac bulunamadi.']]);
        }

        $active = $this->active($user)->get();

        if ($active->count() >= self::MAX_ACTIVE) {
            throw ValidationException::withMessages(['name' => ['En fazla '.self::MAX_ACTIVE.' teslim yetkilisi tanimlanabilir.']]);
        }

        $name = trim($data['name']);

        $duplicate = $active->contains(fn (AuthorizedPickup $p) => mb_strtolower($p->name) === mb_strtolower($name)
            && $p->vehicle_id === ($vehicleId === null ? null : (int) $vehicleId));

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => ['Bu kisi zaten teslim yetkilisi olarak tanimli.']]);
        }

        $pickup = new AuthorizedPickup;
        $pickup->forceFill([
            'user_id' => $user->id,
            'vehicle_id' => $vehicleId,
            'name' => $name,
            'phone' => $data['phone'] ?? null,
            'relation' => $data['relation'] ?? null,
            'valid_until' => isset($data['valid_until']) ? Carbon::parse($data['valid_until'])->utc() : null,
        ])->save();

        AuditLog::record('pickup.authorized', $pickup, ['name' => $name, 'vehicle_id' => $vehicleId], null, $user);

        return response()->json(['data' => $this->present($pickup->load('vehicle'))], 201);
    }

    public function destroy(Request $request, int $pickup): JsonResponse
    {
        $user = $request->user();

        $model = AuthorizedPickup::where('user_id', $user->id)->whereNull('revoked_at')->findOrFail($pickup);

        $model->forceFill(['revoked_at' => now()])->save();

        AuditLog::record('pickup.revoked', $model, ['name' => $model->name], null, $user);

        return response()->json(['data' => $this->present($model->load('vehicle'))]);
    }

    private function active(User $user): Builder
    {
        return AuthorizedPickup::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('valid_until')->orWhere('valid_until', '>', now()));
    }

    private function present(AuthorizedPickup $pickup): array
    {
        return [
            'id' => $pickup->id,
            'name' => $pickup->name,
            'phone' => $pickup->phone,
            'relation' => $pickup->relation,
            'vehicle' => $pickup->vehicle ? [
                'id' => $pickup->vehicle->id,
                'plate' => $pickup->vehicle->plate,
                'plate_formatted' => PlateNormalizer::format($pickup->vehicle->plate),
            ] : null,
            'valid_until' => $pickup->valid_until?->toIso8601String(),
            'revoked_at' => $pickup->revoked_at?->toIso8601String(),
            'created_at' => $pickup->created_at?->toIso8601String(),
        ];
    }
}
