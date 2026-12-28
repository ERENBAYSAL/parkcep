<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SessionStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\PlateNormalizer;
use App\Services\SessionCorrectionService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Giris ve cikis fisi verisi. Fis, ekranda gosterilir ve yazdirilir (kagit zorunlu degildir).
 * Teslim kodu BU yanitta ASLA yer almaz: yalnizca giris aninda bir kez verilir.
 */
class SessionReceiptController extends Controller
{
    public function __construct(private SessionCorrectionService $corrections) {}

    public function show(Request $request, ParkingLot $parkingLot, int $session): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot)
                && ($user->hasStaffPermission(StaffPermission::VehicleEntryExit)
                    || $user->hasStaffPermission(StaffPermission::RecordPayment)),
            403,
            'Bu otoparkin fislerini gorme yetkiniz yok.'
        );

        $data = $request->validate(['type' => ['sometimes', 'nullable', Rule::in(['entry', 'exit'])]]);

        $model = ParkingSession::where('parking_lot_id', $parkingLot->id)->with('parkingSpot')->findOrFail($session);
        $completed = $model->status === SessionStatus::Completed;
        $type = $data['type'] ?? ($completed ? 'exit' : 'entry');

        if ($type === 'exit' && ! $completed) {
            return response()->json([
                'message' => 'Cikis fisi yalnizca tamamlanmis islem icin alinabilir.',
                'code' => 'session_not_completed',
            ], 409);
        }

        $state = $type === 'exit' ? $this->corrections->stateOf($model) : null;
        $entryAt = $type === 'exit' ? $state['entry_at'] : $model->entry_at;
        $exitAt = $type === 'exit' ? $state['exit_at'] : null;

        $names = User::withoutGlobalScopes()
            ->whereIn('id', array_filter([$model->entry_by_id, $type === 'exit' ? $model->exit_by_id : null]))
            ->pluck('name', 'id');

        $payload = [
            'type' => $type,
            'number' => ($type === 'entry' ? 'G' : 'C').'-'.str_pad((string) $model->id, 6, '0', STR_PAD_LEFT),
            'verify_code' => $this->verifyCode($model, $type, $entryAt, $exitAt),
            'issued_at' => now()->toIso8601String(),
            'business' => Business::withoutGlobalScopes()->whereKey($parkingLot->business_id)->value('name'),
            'lot' => $parkingLot->name,
            'address' => $parkingLot->address ?? null,
            'plate' => $model->plate,
            'plate_formatted' => PlateNormalizer::format($model->plate),
            'vehicle' => [
                'brand' => $model->vehicle_brand,
                'model' => $model->vehicle_model,
                'color' => $model->vehicle_color,
            ],
            'spot' => $model->parkingSpot?->code,
            'source' => $model->subscription_id !== null ? 'subscription' : ($model->reservation_id !== null ? 'reservation' : 'walk_in'),
            'entry_at' => $entryAt->toIso8601String(),
            'exit_at' => $exitAt?->toIso8601String(),
            'duration_minutes' => $state !== null ? intdiv($state['duration_seconds'], 60) : null,
            'drop_off' => ['name' => $model->drop_off_name, 'phone' => $model->drop_off_phone],
            'has_pickup_code' => $model->pickup_code_hash !== null,
            'staff' => [
                'entry' => $names[$model->entry_by_id] ?? null,
                'exit' => $type === 'exit' ? ($names[$model->exit_by_id] ?? null) : null,
            ],
        ];

        if ($state !== null) {
            $payload['fee'] = [
                'kurus' => $state['fee_kurus'],
                'formatted' => Money::format($state['fee_kurus']),
                'corrected' => $state['corrections_count'] > 0 && $state['fee_kurus'] !== (int) $model->fee_kurus,
                'original_formatted' => Money::format((int) $model->fee_kurus),
                // Ucret sonradan duzeltildiyse ilk hesaptaki indirim fiste gosterilmez.
                'campaign' => $state['fee_kurus'] === (int) $model->fee_kurus ? CampaignService::present($model->fee_breakdown) : null,
            ];
            $payload['payment'] = $state['payment_id'] !== null ? [
                'method' => $state['payment_method'],
                'amount_formatted' => Money::format($state['payment_amount_kurus']),
            ] : null;
            $payload['handover'] = [
                'type' => $model->handover_type,
                'name' => $model->pickup_name,
                'phone' => $model->pickup_phone,
                'relation' => $model->pickup_relation,
                'reason' => $model->handover_reason,
                'id_checked' => $model->handover_id_checked,
            ];
        }

        return response()->json(['data' => $payload]);
    }

    /** Fisin gercekligini gostermek icin kisa, tahmin edilemeyen kod (uygulama anahtariyla uretilir). */
    private function verifyCode(ParkingSession $session, string $type, $entryAt, $exitAt): string
    {
        $material = implode(':', [
            'receipt', $type, $session->id, $session->plate, $entryAt->getTimestamp(), $exitAt?->getTimestamp() ?? 0,
        ]);

        return strtoupper(substr(hash_hmac('sha256', $material, (string) config('app.key')), 0, 8));
    }
}
