<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\RespondsToExtension;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\ReservationExtensionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Musteri kendi rezervasyonunu uzatir; baska musterinin kaydi 404 doner. */
class ReservationExtensionController extends Controller
{
    use RespondsToExtension;

    public function __invoke(Request $request, int $reservation): JsonResponse
    {
        $model = Reservation::where('user_id', $request->user()->id)->findOrFail($reservation);

        $data = $request->validate([
            'extra_minutes' => [
                'required', 'integer',
                'min:'.ReservationExtensionService::MIN_STEP_MINUTES,
                'max:'.ReservationExtensionService::MAX_EXTRA_MINUTES,
            ],
        ]);

        return $this->extensionResponse($request, $model, (int) $data['extra_minutes']);
    }
}
