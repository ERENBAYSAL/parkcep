<?php

namespace App\Enums;

enum StaffPermission: string
{
    case VehicleEntryExit = 'vehicle_entry_exit';
    case QrVerify = 'qr_verify';
    case EditSpots = 'edit_spots';
    case RecordPayment = 'record_payment';
    case ViewRevenueReports = 'view_revenue_reports';
}
