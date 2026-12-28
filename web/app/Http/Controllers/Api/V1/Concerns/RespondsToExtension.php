<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationExtensionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Musteri ve personel uzatma uclarinin ortak yanit bicimi. */
trait RespondsToExtension
{
    protected function extensionResponse(Request $request, Reservation $model, int $extra): JsonResponse
    {
        $actor = $request->user();
        $isCustomer = $actor->isCustomer();

        $result = app(ReservationExtensionService::class)->extend($actor, $model, $extra);

        if ($result['conflict'] !== null) {
            $conflict = $result['conflict'];

            $body = [
                'message' => $this->conflictMessage($conflict['reason'], $isCustomer),
                'code' => 'extension_conflict',
                'reason' => $conflict['reason'],
                'max_extra_minutes' => $conflict['max_extra_minutes'],
            ];

            $details = $this->conflictDetails($request, $conflict, $isCustomer);

            if ($details !== null) {
                $body['details'] = $details;
            }

            return response()->json($body, 409);
        }

        $reservation = $result['reservation']->load(
            $isCustomer ? ['parkingLot', 'parkingSpot'] : ['parkingLot', 'parkingSpot', 'user']
        );

        return (new ReservationResource($reservation))
            ->additional(['extension' => $result['extension']])
            ->response();
    }

    private function conflictMessage(string $reason, bool $isCustomer): string
    {
        return match ($reason) {
            'spot_reserved' => $isCustomer
                ? 'Park yeri uzatma suresinde baska bir rezervasyon icin ayrilmis; bu kadar uzatilamaz.'
                : 'Uzatma reddedildi: park yeri bu surede baska bir rezervasyona ayrilmis. Musteriyi bilgilendirin; '
                    .'aracin cikisi veya park yerinin degistirilmesi gerekebilir.',
            'spot_subscription' => 'Park yeri uzatma suresinde bir aboneye ayrilmis; bu kadar uzatilamaz.',
            'lot_closed' => 'Otopark uzatma suresinde gecici olarak kapali; bu kadar uzatilamaz.',
            'outside_hours' => 'Uzatma otoparkin calisma saatleri disina tasiyor; bu kadar uzatilamaz.',
            default => 'Arac uzatma suresinde baska bir rezervasyonda; bu kadar uzatilamaz.',
        };
    }

    /** Baska musterinin bilgisi yalnizca personele ve yalnizca ayni otoparktaki cakismalar icin gosterilir. */
    private function conflictDetails(Request $request, array $conflict, bool $isCustomer): ?array
    {
        if ($conflict['reason'] === 'spot_reserved' && ! $isCustomer) {
            return [
                'reservations' => ReservationResource::collection($conflict['reservations'])->resolve($request),
            ];
        }

        if ($conflict['reason'] === 'lot_closed' && $conflict['closure'] !== null) {
            return [
                'closure' => [
                    'starts_at' => $conflict['closure']->starts_at->toIso8601String(),
                    'ends_at' => $conflict['closure']->ends_at->toIso8601String(),
                ],
            ];
        }

        return null;
    }
}
