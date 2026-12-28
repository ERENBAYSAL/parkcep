<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ParkingLot;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gösterge paneli: ekranın ihtiyaç duyduğu tüm özetler TEK istekte.
 * Her parça kendi raporunu kullanır; bu yüzden yetki, otopark sınırı ve sayılar rapor ekranlarıyla aynıdır.
 * Kullanıcının göremediği raporun parçası yanıta hiç konmaz.
 */
class DashboardController extends Controller
{
    public function __construct(private ReportRegistry $registry) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $reports = [];

        foreach ($this->registry->all() as $report) {
            if ($report->canView($user)) {
                $reports[$report->key()] = $report;
            }
        }

        // Görülebilir otoparklar: yönetici -> işletmenin hepsi, personel -> atandıkları.
        $lotIds = ($user->isBusinessAdmin()
            ? ParkingLot::query()->pluck('id')
            : $user->assignedParkingLots()->pluck('parking_lots.id'))
            ->map(fn ($id) => (int) $id)
            ->all();

        $zone = ReportFilters::TIMEZONE;
        $today = CarbonImmutable::now($zone)->toDateString();
        $day = fn (int $offset) => CarbonImmutable::parse($today, $zone)->addDays($offset)->toDateString();
        $filters = fn (string $from, string $to, ?string $status = null) => new ReportFilters((int) $user->business_id, $lotIds, null, $from, $to, $status);

        $data = ['allowed' => array_keys($reports)];

        if (isset($reports['occupancy'])) {
            $f = $filters($day(-29), $today);

            $data['occupancy'] = [
                'summary' => $reports['occupancy']->summary($f),
                'lots' => $reports['occupancy']->page($f, 50)['rows'],
            ];
        }

        if (isset($reports['entries-exits'])) {
            $data['entries'] = $reports['entries-exits']->summary($filters($today, $today));
        }

        if (isset($reports['reservations'])) {
            $f = $filters($today, $today);

            $data['reservations'] = [
                'summary' => $reports['reservations']->summary($f),
                'rows' => $reports['reservations']->page($f, 8)['rows'],
            ];
        }

        if (isset($reports['revenue'])) {
            $week = [];

            foreach ([-6, -5, -4, -3, -2, -1, 0] as $offset) {
                $date = $day($offset);

                $week[] = [
                    'date' => $date,
                    'total' => (int) $reports['revenue']->summary($filters($date, $date))['collected_kurus'],
                ];
            }

            $data['revenue'] = ['week' => $week];
        }

        if (isset($reports['subscriptions'])) {
            $data['expiring'] = (int) $reports['subscriptions']->page($filters($day(-30), $day(30), 'expiring_soon'), 1)['total'];
        }

        return response()->json($data);
    }
}
