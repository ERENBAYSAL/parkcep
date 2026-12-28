<?php

namespace App\Enums;

enum SubscriptionModel: string
{
    /** Abone, otoparktaki uygun bir yeri kullanir; belirli bir yer garanti edilmez. */
    case General = 'general';

    /** Aboneye belirli bir park yeri atanir; cakisan donemlerde baska aboneye verilemez. */
    case FixedSpot = 'fixed_spot';
}
