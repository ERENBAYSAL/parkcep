<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Firmaların kendi yaptığı kayıt başvuruları. Sonuç, BusinessController::updateStatus ile verilir. */
class BusinessApplicationController extends Controller
{
    private const STATUSES = [
        'pending' => [BusinessStatus::Pending],
        // Onaylanan firma sonradan devre dışı bırakılmış olabilir.
        'approved' => [BusinessStatus::Active, BusinessStatus::Disabled],
        'rejected' => [BusinessStatus::Rejected],
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(self::STATUSES))],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $status = $data['status'] ?? 'pending';
        $term = isset($data['search']) ? '%'.addcslashes($data['search'], '%_\\').'%' : null;

        $page = $this->query($status)
            ->when($term, fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('name', 'like', $term)->orWhere('tax_number', 'like', $term)->orWhere('email', 'like', $term)))
            ->with(['reviewedBy:id,name', 'users' => fn ($query) => $query->where('role', UserRole::BusinessAdmin->value)])
            // Bekleyenlerde en eski başvuru önce; sonuçlananlarda en son incelenen önce.
            ->when($status === 'pending', fn (Builder $q) => $q->orderBy('id'), fn (Builder $q) => $q->orderByDesc('reviewed_at')->orderByDesc('id'))
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Business $b) => $this->present($b))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'counts' => collect(self::STATUSES)->map(fn ($_, string $key) => $this->query($key)->count()),
        ]);
    }

    /** Yönetici firmayı arayıp telefonun firmaya ait olduğunu teyit edince işaretler; yanlış işaret geri alınabilir. */
    public function verifyPhone(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate(['verified' => ['required', 'boolean']]);

        abort_if($business->phone === null, 404);

        if ($data['verified'] !== ($business->phone_verified_at !== null)) {
            $business->forceFill(['phone_verified_at' => $data['verified'] ? now() : null])->save();
            AuditLog::record($data['verified'] ? 'business.phone_verified' : 'business.phone_unverified', $business, [], $business->id);
        }

        return response()->json(['data' => $this->present($business->load(['reviewedBy:id,name', 'users']))]);
    }

    /** Vergi numarası yalnızca firmanın kendi başvurusunda bulunur; platformun açtığı işletmeler listelenmez. */
    private function query(string $status): Builder
    {
        return Business::whereNotNull('tax_number')->whereIn('status', self::STATUSES[$status]);
    }

    private function present(Business $business): array
    {
        return [
            'id' => $business->id,
            'name' => $business->name,
            'status' => $business->status->value,
            'company_type' => $business->company_type?->label(),
            'tax_office' => $business->tax_office,
            'tax_number' => $business->tax_number,
            'phone' => $business->phone,
            'phone_verified' => $business->phone_verified_at !== null,
            'email' => $business->email,
            'email_verified' => $business->users->contains(fn (User $user) => $user->email_verified_at !== null),
            'city' => $business->city,
            'district' => $business->district,
            'address' => $business->address,
            'applied_at' => $business->created_at?->toIso8601String(),
            'reviewed_at' => $business->reviewed_at?->toIso8601String(),
            'reviewed_by' => $business->reviewedBy?->name,
            'review_note' => $business->review_note,
        ];
    }
}
