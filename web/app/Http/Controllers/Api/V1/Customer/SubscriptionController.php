<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Musteri yalnizca kendi aboneliklerini gorur; baska musterinin kaydi 404 doner. */
class SubscriptionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'upcoming', 'expired', 'cancelled', 'expiring_soon'])],
        ]);

        $query = Subscription::where('user_id', $request->user()->id)
            ->with(['parkingLot:id,name', 'parkingSpot'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id');

        if (isset($data['status'])) {
            $query->withStatus($data['status']);
        }

        return SubscriptionResource::collection($query->paginate(50));
    }

    public function show(Request $request, int $subscription): SubscriptionResource
    {
        $model = Subscription::where('user_id', $request->user()->id)
            ->with(['parkingLot:id,name', 'parkingSpot'])
            ->findOrFail($subscription);

        return new SubscriptionResource($model);
    }
}
