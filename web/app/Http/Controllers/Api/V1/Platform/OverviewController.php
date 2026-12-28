<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\FeedbackTicket;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Platform yoneticisi ozeti: hesap, guvenlik ve destek gostergeleri.
 * Isletmelerin operasyon verisi (gelir, islem, rezervasyon) bilerek burada yer ALMAZ.
 */
class OverviewController extends Controller
{
    public function overview(): JsonResponse
    {
        $admins = User::where('role', UserRole::BusinessAdmin->value);

        $withoutTwoFactor = (clone $admins)
            ->whereNotNull('activated_at')
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $user) => ! $user->hasTwoFactorEnabled())
            ->count();

        return response()->json(['data' => [
            'businesses' => [
                'total' => Business::count(),
                'active' => Business::where('status', BusinessStatus::Active->value)->count(),
                'disabled' => Business::whereIn('status', [BusinessStatus::Disabled->value, BusinessStatus::Rejected->value])->count(),
                'pending' => Business::where('status', BusinessStatus::Pending->value)->count(),
                'new_30d' => Business::where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'accounts' => [
                'business_admins' => (clone $admins)->count(),
                'staff' => User::where('role', UserRole::Staff->value)->count(),
                'customers' => User::where('role', UserRole::Customer->value)->count(),
                'admins_without_two_factor' => $withoutTwoFactor,
                'pending_activations' => (clone $admins)->whereNull('activated_at')->count(),
            ],
            'facilities' => [
                'lots' => ParkingLot::withoutGlobalScopes()->count(),
                'spots' => ParkingSpot::withoutGlobalScopes()->count(),
            ],
            'feedback' => [
                'new' => FeedbackTicket::where('status', 'new')->count(),
                'in_progress' => FeedbackTicket::where('status', 'in_progress')->count(),
                'high_priority_open' => FeedbackTicket::whereIn('status', ['new', 'in_progress'])->where('priority', 'high')->count(),
            ],
        ]]);
    }

    /** Tek isletmenin hesap duzeyi ozeti (operasyon verisi yok). */
    public function businessSummary(Business $business): JsonResponse
    {
        $users = User::where('business_id', $business->id)->get();
        $admins = $users->where('role', UserRole::BusinessAdmin);
        $staff = $users->where('role', UserRole::Staff);

        $lastActivity = AuditLog::withoutGlobalScopes()->where('business_id', $business->id)->max('created_at');

        return response()->json(['data' => [
            'id' => $business->id,
            'name' => $business->name,
            'status' => $business->status->value,
            'created_at' => $business->created_at?->toIso8601String(),
            'lots' => ParkingLot::withoutGlobalScopes()->where('business_id', $business->id)->count(),
            'spots' => ParkingSpot::withoutGlobalScopes()->where('business_id', $business->id)->count(),
            'admins' => $admins->count(),
            'staff' => $staff->count(),
            'active_staff' => $staff->where('is_active', true)->count(),
            'admins_without_two_factor' => $admins->filter(fn (User $u) => $u->activated_at !== null && ! $u->hasTwoFactorEnabled())->count(),
            'pending_activations' => $admins->filter(fn (User $u) => $u->activated_at === null)->count(),
            'admin_email_verified' => $admins->contains(fn (User $u) => $u->email_verified_at !== null),
            'company' => $business->tax_number === null ? null : [
                'type' => $business->company_type?->label(),
                'tax_office' => $business->tax_office,
                'tax_number' => $business->tax_number,
                'phone' => $business->phone,
                'email' => $business->email,
                'address' => implode(', ', array_filter([$business->address, $business->district, $business->city])),
            ],
            'last_activity_at' => $lastActivity ? Carbon::parse($lastActivity)->toIso8601String() : null,
        ]]);
    }

    /** Platform yoneticilerinin yaptigi islemlerin kaydi (denetim kaydindan, salt okunur). */
    public function activity(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        $platformIds = User::where('role', UserRole::PlatformAdmin->value)->pluck('id');

        $page = AuditLog::withoutGlobalScopes()
            ->whereIn('user_id', $platformIds)
            ->orderByDesc('id')
            ->paginate($data['per_page'] ?? 30);

        $users = User::whereIn('id', $page->getCollection()->pluck('user_id')->unique())->pluck('name', 'id');
        $businesses = Business::withoutGlobalScopes()
            ->whereIn('id', $page->getCollection()->pluck('business_id')->filter()->unique())
            ->pluck('name', 'id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $users[$log->user_id] ?? null,
                'business' => $log->business_id !== null ? ($businesses[$log->business_id] ?? null) : null,
                'subject' => $log->subject_type !== null ? ['type' => class_basename($log->subject_type), 'id' => $log->subject_id] : null,
                'metadata' => $log->metadata,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
