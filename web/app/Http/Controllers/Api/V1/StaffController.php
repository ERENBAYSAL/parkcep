<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ActivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $staff = User::query()
            ->where('business_id', $request->user()->business_id)
            ->where('role', UserRole::Staff->value)
            ->with(['permissions', 'assignedParkingLots'])
            ->orderBy('name')
            ->paginate(50);

        return StaffResource::collection($staff);
    }

    public function store(Request $request, ActivationService $activation): JsonResponse
    {
        $admin = $request->user();
        $data = $this->validated($request, $admin, creating: true);

        [$staff, $code] = DB::transaction(function () use ($data, $admin, $activation) {
            $staff = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::random(40),
            ]);
            $staff->forceFill([
                'role' => UserRole::Staff,
                'business_id' => $admin->business_id,
                'is_active' => true,
            ]);
            $staff->save();

            $this->syncPermissions($staff, $data['permissions'] ?? []);
            $staff->assignedParkingLots()->sync($data['parking_lot_ids'] ?? []);

            $code = $activation->issue($staff);

            AuditLog::record('staff.created', $staff, [
                'permissions' => $data['permissions'] ?? [],
                'parking_lot_ids' => $data['parking_lot_ids'] ?? [],
            ]);

            return [$staff, $code];
        });

        return response()->json([
            'staff' => new StaffResource($staff->load(['permissions', 'assignedParkingLots'])),
            'activation_code' => $code,
            'activation_expires_in_hours' => ActivationService::TTL_HOURS,
        ], 201);
    }

    public function update(Request $request, int $staff): StaffResource
    {
        $admin = $request->user();
        $member = $this->findStaff($admin, $staff);
        $data = $this->validated($request, $admin, creating: false);

        DB::transaction(function () use ($data, $member) {
            if (array_key_exists('name', $data)) {
                $member->name = $data['name'];
            }

            if (array_key_exists('is_active', $data)) {
                $member->is_active = $data['is_active'];
            }

            $member->save();

            if (array_key_exists('permissions', $data)) {
                $this->syncPermissions($member, $data['permissions']);
            }

            if (array_key_exists('parking_lot_ids', $data)) {
                $member->assignedParkingLots()->sync($data['parking_lot_ids']);
            }
        });

        // Pasife alinan personelin acik oturumlari hemen kapatilir.
        if (! $member->is_active) {
            $member->tokens()->delete();
        }

        AuditLog::record('staff.updated', $member, ['fields' => array_keys($data)]);

        return new StaffResource($member->load(['permissions', 'assignedParkingLots']));
    }

    public function resendActivation(Request $request, int $staff, ActivationService $activation): JsonResponse
    {
        $member = $this->findStaff($request->user(), $staff);

        if ($member->activated_at !== null) {
            return response()->json(['message' => 'Hesap zaten aktive edilmis.'], 422);
        }

        $code = $activation->issue($member);

        AuditLog::record('staff.activation_reissued', $member);

        return response()->json([
            'activation_code' => $code,
            'activation_expires_in_hours' => ActivationService::TTL_HOURS,
        ]);
    }

    private function validated(Request $request, User $admin, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        $rules = [
            'name' => [$required, 'string', 'max:150'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(StaffPermission::class)],
            'parking_lot_ids' => ['sometimes', 'array'],
            'parking_lot_ids.*' => [
                'integer', 'distinct',
                Rule::exists('parking_lots', 'id')->where('business_id', $admin->business_id),
            ],
        ];

        if ($creating) {
            $rules['email'] = ['required', 'string', 'email', 'max:255', 'unique:users,email'];
        } else {
            $rules['is_active'] = ['sometimes', 'boolean'];
        }

        return $request->validate($rules);
    }

    private function syncPermissions(User $staff, array $permissions): void
    {
        $staff->permissions()->delete();

        foreach ($permissions as $permission) {
            $staff->permissions()->create(['permission' => $permission]);
        }
    }

    /** Yalnizca yoneticinin kendi isletmesindeki personel; digerleri 404. */
    private function findStaff(User $admin, int $id): User
    {
        return User::query()
            ->where('business_id', $admin->business_id)
            ->where('role', UserRole::Staff->value)
            ->findOrFail($id);
    }
}
