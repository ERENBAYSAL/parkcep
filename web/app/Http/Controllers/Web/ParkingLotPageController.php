<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ParkingLot;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ParkingLotPageController extends Controller
{
    /** Baska isletmenin otoparki 404, atanmamis personel 403: sayfa kabugu bile gosterilmez. */
    public function show(Request $request, int $lot): View
    {
        $model = ParkingLot::findOrFail($lot);

        abort_unless($request->user()->canAccessParkingLot($model), 403);

        return view('parking-lots.show', ['lot' => $model]);
    }
}
