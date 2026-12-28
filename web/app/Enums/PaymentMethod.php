<?php

namespace App\Enums;

/** Kart yalnizca "kartla odeme alindi" kaydidir; sistem gercek kart islemi yapmaz. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
}
