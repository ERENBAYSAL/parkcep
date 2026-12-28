<?php

namespace App\Enums;

enum CompanyType: string
{
    case Sole = 'sole';
    case Limited = 'limited';
    case JointStock = 'joint_stock';
    case Cooperative = 'cooperative';
    case PublicBody = 'public';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Sole => 'Şahıs işletmesi',
            self::Limited => 'Limited şirket',
            self::JointStock => 'Anonim şirket',
            self::Cooperative => 'Kooperatif',
            self::PublicBody => 'Belediye / kamu kurumu',
            self::Other => 'Diğer',
        };
    }

    /** Şahıs işletmesinin vergi numarası yetkilinin 11 haneli kimlik numarası olabilir; diğerleri 10 hanelidir. */
    public function taxNumberPattern(): string
    {
        return $this === self::Sole ? '/^(\d{10}|\d{11})$/' : '/^\d{10}$/';
    }
}
