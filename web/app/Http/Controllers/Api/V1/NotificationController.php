<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Bildirim merkezi. Her sorgu user_id ile sinirlidir: kullanici yalnizca kendi bildirimlerini gorur
 * ve degistirir; baskasinin bildirimi 404 doner. Bildirimler silinmez.
 */
class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'unread' => ['sometimes', 'boolean'],
        ]);

        $query = UserNotification::where('user_id', $request->user()->id)->orderByDesc('id');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        return NotificationResource::collection($query->paginate(30))
            ->additional(['unread_count' => $this->unread($request)]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->unread($request)]);
    }

    /**
     * Idempotent: zaten okunmus bildirimin okunma zamani degismez.
     *
     * Yanit "data" altina ACIKCA sarilir: NotificationResource'in kendi "data" alani (bildirim icerigi)
     * oldugu icin Laravel tek kaynagi otomatik sarmaz; liste yanitiyla ayni sekli korumak icin elle sarilir.
     */
    public function markRead(Request $request, int $notification): JsonResponse
    {
        $model = UserNotification::where('user_id', $request->user()->id)->findOrFail($notification);

        if ($model->read_at === null) {
            $model->forceFill(['read_at' => now()])->save();
        }

        return response()->json([
            'data' => (new NotificationResource($model))->resolve($request),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $marked = UserNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['marked' => $marked, 'unread_count' => 0]);
    }

    private function unread(Request $request): int
    {
        return UserNotification::where('user_id', $request->user()->id)->whereNull('read_at')->count();
    }
}
