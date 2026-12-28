<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignResource;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Services\CampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** İşletme yöneticisinin kampanyaları. Değişiklikler yalnızca sonraki girişlere uygulanır. */
class CampaignController extends Controller
{
    public function __construct(private CampaignService $campaigns) {}

    public function index(): AnonymousResourceCollection
    {
        return CampaignResource::collection($this->query()->orderByDesc('starts_at')->orderByDesc('id')->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        $campaign = $this->save($request, new Campaign);

        return (new CampaignResource($campaign))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $campaign): CampaignResource
    {
        return new CampaignResource($this->save($request, Campaign::findOrFail($campaign)));
    }

    /** Durdurur veya yeniden başlatır. */
    public function updateStatus(Request $request, int $campaign): CampaignResource|JsonResponse
    {
        $data = $request->validate(['paused' => ['required', 'boolean']]);
        $model = Campaign::findOrFail($campaign);

        if ($model->state() === 'ended') {
            return $this->fail('Bu kampanya sona erdi. Yeni bir kampanya oluşturun veya bitiş tarihini uzatın.', 'campaign_ended');
        }

        if ($data['paused'] !== ($model->paused_at !== null)) {
            $model->forceFill(['paused_at' => $data['paused'] ? now() : null])->save();
            $this->changed($model, $data['paused'] ? 'campaign.paused' : 'campaign.resumed');
        }

        return new CampaignResource($this->fresh($model));
    }

    /** Hiçbir işlemde yer almamış kampanya silinebilir; kullanılmış olan geçmiş kayıtlar için saklanır. */
    public function destroy(int $campaign): JsonResponse
    {
        $model = Campaign::findOrFail($campaign);

        $used = ParkingSession::where('business_id', $model->business_id)
            ->whereJsonContains('campaign_offers', [['id' => $model->id]])
            ->exists();

        if ($used) {
            return $this->fail('Bu kampanya araç girişlerinde kullanıldı, silinemez. Bunun yerine durdurabilirsiniz.', 'campaign_used');
        }

        DB::transaction(function () use ($model) {
            $this->changed($model, 'campaign.deleted');
            $model->delete();
        });

        $this->campaigns->forget($model->business_id);

        return response()->json(null, 204);
    }

    private function save(Request $request, Campaign $campaign): Campaign
    {
        $percent = $request->input('discount_type') !== Campaign::AMOUNT;

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'discount_type' => ['required', Rule::in([Campaign::PERCENT, Campaign::AMOUNT])],
            'discount_value' => ['required', 'integer', 'min:1', $percent ? 'max:100' : 'max:10000000'],
            'audience' => ['required', Rule::in(Campaign::AUDIENCES)],
            'min_minutes' => ['nullable', 'integer', 'min:0', 'max:43200'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:starts_on',
                'after_or_equal:'.now(CampaignService::TIMEZONE)->toDateString(),
            ],
            'parking_lot_ids' => ['nullable', 'array'],
            // TenantScope: başka işletmenin otoparkı seçilemez.
            'parking_lot_ids.*' => ['integer', Rule::in(ParkingLot::pluck('id')->all())],
        ], [
            'name.required' => 'Kampanya adını girin.',
            'name.min' => 'Kampanya adı en az 3 karakter olmalı.',
            'discount_value.required' => 'İndirimi girin.',
            'discount_value.min' => $percent ? 'İndirim en az %1 olmalı.' : 'İndirim 0 TL’den büyük olmalı.',
            'discount_value.max' => $percent ? 'İndirim en fazla %100 olabilir.' : 'İndirim tutarı çok yüksek.',
            'starts_on.required' => 'Başlangıç tarihini seçin.',
            'ends_on.required' => 'Bitiş tarihini seçin.',
            'ends_on.after_or_equal' => 'Bitiş tarihi başlangıçtan veya bugünden önce olamaz.',
            'parking_lot_ids.*.in' => 'Seçilen otopark bulunamadı.',
        ]);

        $isNew = ! $campaign->exists;
        $day = fn (string $date) => Carbon::parse($date, CampaignService::TIMEZONE)->startOfDay();
        $weekdays = collect($data['weekdays'] ?? [])->map(fn ($d) => (int) $d)->sort()->values();

        DB::transaction(function () use ($request, $campaign, $data, $day, $weekdays, $isNew) {
            $campaign->forceFill([
                'name' => trim($data['name']),
                'discount_type' => $data['discount_type'],
                'discount_value' => (int) $data['discount_value'],
                'audience' => $data['audience'],
                'min_minutes' => (int) ($data['min_minutes'] ?? 0),
                'weekdays' => in_array($weekdays->count(), [0, 7], true) ? null : $weekdays->all(),
                'starts_at' => $day($data['starts_on'])->utc(),
                'ends_at' => $day($data['ends_on'])->addDay()->utc(),
            ]);

            if ($isNew) {
                $campaign->forceFill([
                    'business_id' => $request->user()->business_id,
                    'created_by_id' => $request->user()->id,
                ]);
            }

            $campaign->save();
            $campaign->parkingLots()->sync($data['parking_lot_ids'] ?? []);
            $this->changed($campaign, $isNew ? 'campaign.created' : 'campaign.updated');
        });

        $this->campaigns->forget($campaign->business_id);

        return $this->fresh($campaign);
    }

    private function changed(Campaign $campaign, string $action): void
    {
        AuditLog::record($action, $campaign, [
            'name' => $campaign->name,
            'discount' => Campaign::discountLabel($campaign->discount_type, $campaign->discount_value),
        ], $campaign->business_id);

        $this->campaigns->forget($campaign->business_id);
    }

    private function query()
    {
        return Campaign::with('parkingLots:id,name')->withCount('sessions')->withSum('sessions', 'discount_kurus');
    }

    private function fresh(Campaign $campaign): Campaign
    {
        return $this->query()->findOrFail($campaign->id);
    }

    private function fail(string $message, string $code): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], 409);
    }
}
