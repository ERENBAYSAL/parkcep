<?php

namespace App\Http\Resources;

use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * DIKKAT: Bu kaynagin dizisinde "data" anahtari (bildirim icerigi) bulundugu icin Laravel tek bir
 * kaynagi {"data": ...} icine KENDILIGINDEN SARMAZ. Koleksiyon (liste) yanitlari etkilenmez.
 * Tek bildirim donerken yaniti elle sarin: ['data' => (new NotificationResource($m))->resolve($request)].
 *
 * @mixin UserNotification
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'data' => $this->data ?? [],
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
