<?php

/**
 * Gizlilik / KVKK aydınlatma sayfasında görünen kurum bilgileri. Canlıya çıkarken .env dosyasında gerçek değerlerle doldurun.
 */
return [
    'company' => env('LEGAL_COMPANY', 'Park Yönetim Sistemi'),
    'contact_email' => env('LEGAL_CONTACT_EMAIL', 'destek@example.com'),
    'address' => env('LEGAL_ADDRESS', ''),
    'updated_at' => '28 Aralık 2026',
];
