<?php

namespace App\Enums;

enum UserRole: string
{
    case PlatformAdmin = 'platform_admin';
    case BusinessAdmin = 'business_admin';
    case Staff = 'staff';
    case Customer = 'customer';

    /** Verisi tek bir isletmeye bagli roller. */
    public function isBusinessScoped(): bool
    {
        return in_array($this, [self::BusinessAdmin, self::Staff], true);
    }
}
