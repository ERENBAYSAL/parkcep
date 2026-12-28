<?php

return [

    /*
     * Uygulama bir vekil sunucunun (Nginx, Cloudflare, yük dengeleyici) arkasındaysa onun adresi; birden fazlası virgülle.
     * Boşken yönlendirme başlıklarına güvenilmez: aksi halde herkes sahte IP göndererek deneme sınırını aşabilirdi.
     */
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
