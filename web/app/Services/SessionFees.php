<?php

namespace App\Services;

use App\Models\ParkingSession;
use App\Models\Subscription;
use App\Services\Pricing\FeeCalculator;
use App\Services\Pricing\TariffTerms;
use Carbon\CarbonInterface;

/** Bir park isleminin belirli bir andaki ucreti: tarife, abonelik kapsami ve kampanya birlikte. */
class SessionFees
{
    public function __construct(
        private FeeCalculator $calculator,
        private CampaignService $campaigns,
    ) {}

    /**
     * Bir andaki ucret. Abonelikli islemde yalnizca abonelik kapsami disindaki sure ucretlenir.
     * Donus degeri FeeCalculator ciktisidir; abonelikliyse "subscription", kampanyaliysa "campaign" ayrintisi eklenir.
     */
    public function at(ParkingSession $session, CarbonInterface $at): array
    {
        $terms = TariffTerms::fromArray($session->tariff_terms);
        $coveredUntil = $this->coveredUntil($session);

        if ($coveredUntil === null) {
            return $this->campaigns->apply(
                $this->calculator->between($terms, $session->entry_at, $at),
                $session->campaign_offers,
            );
        }

        $billingStart = $coveredUntil->gt($session->entry_at) ? $coveredUntil : $session->entry_at;
        $excess = max(0, $at->getTimestamp() - $billingStart->getTimestamp());
        $total = max(0, $at->getTimestamp() - $session->entry_at->getTimestamp());

        $calc = $this->calculator->calculate($terms, $excess);
        $calc['subscription'] = [
            'id' => $session->subscription_id,
            'covered_until' => $coveredUntil->toIso8601String(),
            'covered_seconds' => $total - $excess,
            'excess_seconds' => $excess,
        ];

        return $calc;
    }

    /** Abonelik kapsaminin bittigi an: giristeki abonelik bitisi veya (daha erkense) iptal ani. */
    private function coveredUntil(ParkingSession $session): ?CarbonInterface
    {
        if ($session->subscription_id === null || $session->subscription_covered_until === null) {
            return null;
        }

        $until = $session->subscription_covered_until;

        $subscription = Subscription::withoutGlobalScopes()->find($session->subscription_id);

        if ($subscription !== null && $subscription->cancelled_at !== null && $subscription->cancelled_at->lt($until)) {
            $until = $subscription->cancelled_at;
        }

        return $until;
    }
}
