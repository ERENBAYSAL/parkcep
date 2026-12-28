<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\BusinessResource;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Services\ActivationService;
use App\Services\SecurityMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return BusinessResource::collection(
            // Bekleyen ve reddedilen başvurular "Başvurular" sayfasındadır.
            Business::whereIn('status', [BusinessStatus::Active->value, BusinessStatus::Disabled->value])->orderBy('id')->paginate(20)
        );
    }

    public function store(Request $request, ActivationService $activation): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ]);

        [$business, $admin, $code] = DB::transaction(function () use ($data, $activation) {
            $business = Business::create([
                'name' => $data['name'],
                'slug' => Business::uniqueSlug($data['name']),
                'status' => BusinessStatus::Active->value,
            ]);

            // Parola aktivasyonla belirlenir; o zamana kadar tahmin edilemez rastgele deger durur.
            $admin = new User([
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => Str::random(40),
            ]);
            $admin->forceFill([
                'role' => UserRole::BusinessAdmin,
                'business_id' => $business->id,
                'is_active' => true,
            ]);
            $admin->save();

            $code = $activation->issue($admin);

            AuditLog::record('business.created', $business, ['admin_user_id' => $admin->id], $business->id);

            return [$business, $admin, $code];
        });

        return response()->json([
            'business' => new BusinessResource($business),
            'admin' => ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email],
            'activation_code' => $code,
            'activation_expires_in_hours' => ActivationService::TTL_HOURS,
        ], 201);
    }

    public function updateStatus(Request $request, Business $business, SecurityMailer $mailer): BusinessResource
    {
        $data = $request->validate([
            // "Onay bekliyor" yalnızca firmanın kendi başvurusuyla oluşur; elle verilemez.
            'status' => ['required', Rule::enum(BusinessStatus::class)->except([BusinessStatus::Pending])],
            'reason' => ['nullable', 'required_if:status,'.BusinessStatus::Rejected->value, 'string', 'min:5', 'max:500'],
        ], [
            'reason.required_if' => 'Ret gerekçesini yazın; firmaya e-posta ile iletilir.',
            'reason.min' => 'Ret gerekçesi en az 5 karakter olmalı.',
        ]);

        $wasPending = $business->status === BusinessStatus::Pending;
        // Yanlışlıkla reddedilen başvuru sonradan onaylanabilir.
        $isReview = $wasPending || $business->status === BusinessStatus::Rejected;

        if ($data['status'] === BusinessStatus::Rejected->value && ! $wasPending) {
            throw ValidationException::withMessages(['status' => ['Yalnızca onay bekleyen başvuru reddedilebilir.']]);
        }

        $from = $business->status->value;
        $business->status = $data['status'];

        if ($isReview) {
            $business->forceFill([
                'reviewed_at' => now(),
                'reviewed_by_id' => $request->user()->id,
                'review_note' => $business->isActive() ? null : trim((string) ($data['reason'] ?? '')),
            ]);
        }

        $business->save();

        AuditLog::record('business.status_changed', $business, [
            'from' => $from,
            'to' => $business->status->value,
        ], $business->id);

        if ($isReview) {
            $business->users()
                ->where('role', UserRole::BusinessAdmin->value)
                ->get()
                ->each(fn (User $admin) => $mailer->businessReviewed($admin, $business->isActive(), $business->review_note));
        }

        return new BusinessResource($business);
    }
}
