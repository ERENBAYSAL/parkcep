<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Isletmenin denetim kayitlari (yalnizca isletme yoneticisi). Kayitlar degistirilemez ve silinemez;
 * bu uclar yalnizca okur. Yonetici yalnizca kendi isletmesinin kayitlarini gorur.
 */
class AuditLogController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): JsonResponse
    {
        $admin = $this->authorizeAdmin($request);

        $data = $request->validate([
            'action' => ['sometimes', 'nullable', 'string', 'max:100'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $from = $data['date_from'] ?? null;
        $to = $data['date_to'] ?? null;

        if ($from && $to && $to < $from) {
            throw ValidationException::withMessages(['date_to' => ['Bitis tarihi baslangictan once olamaz.']]);
        }

        $query = AuditLog::query()->where('business_id', $admin->business_id);

        if (! empty($data['action'])) {
            $query->where('action', $data['action']);
        }

        if (! empty($data['user_id'])) {
            $query->where('user_id', (int) $data['user_id']);
        }

        // Tarih filtreleri Turkiye gunune gore yorumlanir.
        if ($from) {
            $query->where('created_at', '>=', Carbon::parse($from, 'Europe/Istanbul')->startOfDay()->utc());
        }

        if ($to) {
            $query->where('created_at', '<', Carbon::parse($to, 'Europe/Istanbul')->addDay()->startOfDay()->utc());
        }

        $page = $query->orderByDesc('id')->paginate(self::PER_PAGE);

        $users = User::withoutGlobalScopes()
            ->whereIn('id', $page->getCollection()->pluck('user_id')->filter()->unique()->values())
            ->get(['id', 'name', 'role'])
            ->keyBy('id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'user' => $log->user_id !== null && $users->has($log->user_id)
                    ? [
                        'id' => $log->user_id,
                        'name' => $users[$log->user_id]->name,
                        'role' => $users[$log->user_id]->role->label(),
                    ]
                    : null,
                'subject' => $log->subject_type !== null
                    ? ['type' => class_basename($log->subject_type), 'id' => $log->subject_id]
                    : null,
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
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

    /** Filtre listeleri: bu isletmede gorulen islem turleri ve kayit birakan kullanicilar. */
    public function filters(Request $request): JsonResponse
    {
        $admin = $this->authorizeAdmin($request);

        $base = AuditLog::query()->where('business_id', $admin->business_id);

        $actions = (clone $base)->select('action')->distinct()->orderBy('action')->pluck('action');
        $userIds = (clone $base)->whereNotNull('user_id')->select('user_id')->distinct()->pluck('user_id');

        $users = User::withoutGlobalScopes()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->values();

        return response()->json(['actions' => $actions->values(), 'users' => $users]);
    }

    private function authorizeAdmin(Request $request): User
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->business_id !== null, 403, 'Bu islem icin yetkiniz yok.');

        return $user;
    }
}
