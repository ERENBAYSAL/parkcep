<?php

namespace App\Http\Resources;

use App\Models\SessionCorrection;
use App\Services\SessionCorrectionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SessionCorrection */
class SessionCorrectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'reason' => $this->reason,
            'before' => $this->before,
            'after' => $this->after,
            'fee_before_kurus' => $this->fee_before_kurus,
            'fee_after_kurus' => $this->fee_after_kurus,
            'delta_kurus' => (int) $this->delta_kurus,
            'delta_formatted' => SessionCorrectionService::signed((int) $this->delta_kurus),
            'settlement_method' => $this->settlement_method,
            'created_by' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
