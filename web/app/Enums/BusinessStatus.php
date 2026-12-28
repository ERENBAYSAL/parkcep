<?php

namespace App\Enums;

enum BusinessStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    /** Firma kendisi başvurdu; platform yöneticisi onaylayana kadar giriş yapamaz. */
    case Pending = 'pending';
    case Rejected = 'rejected';
}
