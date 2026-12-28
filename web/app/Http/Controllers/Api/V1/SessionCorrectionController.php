<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SessionStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\SessionCorrectionResource;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\SessionCorrection;
use App\Services\SessionCorrectionService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tamamlanmis park islemlerinin duzeltme gecmisi (gorme) ve duzeltme ekleme (yalnizca isletme yoneticisi). */
class SessionCorrectionController extends Controller
{
    public function __construct(private SessionCorrectionService $corrections) {}

    public function index(Request $request, ParkingLot $parkingLot, int $session): JsonResponse
    {
        $this->authorizeRead($request, $parkingLot);

        $model = $this->findSession($parkingLot, $session);

        $items = SessionCorrection::withoutGlobalScopes()
            ->where('parking_session_id', $model->id)
            ->with('createdBy:id,name')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => SessionCorrectionResource::collection($items)->resolve($request),
            'state' => $this->corrections->present($this->corrections->stateOf($model)),
            'can_correct' => $request->user()->isBusinessAdmin() && $model->status === SessionStatus::Completed,
        ]);
    }

    public function store(Request $request, ParkingLot $parkingLot, int $session): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');

        $model = $this->findSession($parkingLot, $session);

        $data = $request->validate([
            'type' => ['required', Rule::in([
                SessionCorrection::TYPE_TIMES,
                SessionCorrection::TYPE_FEE,
                SessionCorrection::TYPE_PAYMENT_METHOD,
            ])],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'entry_at' => ['nullable', 'date'],
            'exit_at' => ['nullable', 'date'],
            'fee_kurus' => ['required_if:type,fee', 'nullable', 'integer', 'min:0'],
            'payment_method' => ['required_if:type,payment_method', 'nullable', Rule::in(['cash', 'card'])],
            'settlement_method' => ['nullable', Rule::in(['cash', 'card'])],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($data['type'] === SessionCorrection::TYPE_TIMES && empty($data['entry_at']) && empty($data['exit_at'])) {
            throw ValidationException::withMessages(['entry_at' => ['En az bir zaman (giris veya cikis) girin.']]);
        }

        $dryRun = (bool) ($data['dry_run'] ?? false);

        $result = $this->corrections->execute($user, $model, $data, $dryRun);

        if ($dryRun) {
            return response()->json(['preview' => $result['preview'], 'state' => $result['state']]);
        }

        return response()->json([
            'data' => (new SessionCorrectionResource($result['correction']))->resolve($request),
            'preview' => $result['preview'],
            'state' => $result['state'],
        ], 201);
    }

    /** Liste ekranindaki rozet icin: verilen islemlerden duzeltilmis olanlarin ozeti. */
    public function summary(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeRead($request, $parkingLot);

        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn (string $value) => (int) trim($value))
            ->filter(fn (int $value) => $value > 0)
            ->unique()
            ->take(100)
            ->values();

        if ($ids->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $counts = SessionCorrection::withoutGlobalScopes()
            ->where('parking_lot_id', $parkingLot->id)
            ->whereIn('parking_session_id', $ids)
            ->selectRaw('parking_session_id, count(*) as total')
            ->groupBy('parking_session_id')
            ->pluck('total', 'parking_session_id');

        $sessions = ParkingSession::where('parking_lot_id', $parkingLot->id)
            ->whereIn('id', $counts->keys())
            ->get();

        $data = $sessions->map(function (ParkingSession $item) use ($counts) {
            $state = $this->corrections->stateOf($item);

            return [
                'session_id' => $item->id,
                'count' => (int) $counts[$item->id],
                'fee_kurus' => $state['fee_kurus'],
                'fee_formatted' => Money::format($state['fee_kurus']),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    /** Yonetici veya giris-cikis / odeme izinli personel; baska otopark ve isletme erisemez. */
    private function authorizeRead(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless($user->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        abort_unless(
            $user->isBusinessAdmin()
                || $user->hasStaffPermission(StaffPermission::VehicleEntryExit)
                || $user->hasStaffPermission(StaffPermission::RecordPayment),
            403,
            'Bu islem icin yetkiniz yok.'
        );
    }

    private function findSession(ParkingLot $parkingLot, int $id): ParkingSession
    {
        $session = ParkingSession::where('parking_lot_id', $parkingLot->id)->find($id);

        abort_if($session === null, 404);

        return $session;
    }
}
