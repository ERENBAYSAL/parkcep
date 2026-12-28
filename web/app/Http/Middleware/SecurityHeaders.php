<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Tum yanitlara temel tarayici guvenlik basliklari ekler (web ve API). */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if (! $response->headers->has('Content-Security-Policy') && ! $this->isDeveloperPage($response)) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy());
        }

        // HSTS yalnizca canlida ve https uzerinden gonderilir (yerel gelistirmeyi etkilemez).
        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * Yalnizca kendi sunucumuzdaki dosyalar ve bu yanita ozel nonce tasiyan betikler calisir.
     * 'unsafe-eval' Alpine.js ifadeleri icin gereklidir; satir ici stil, dinamik genislik ve renkler icin aciktir.
     */
    private function contentSecurityPolicy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-eval' 'nonce-".Vite::cspNonce()."'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /** Vite gelistirme sunucusu baska porttan yuklenir; Laravel'in hata ayiklama sayfasi satir ici betik kullanir. */
    private function isDeveloperPage(Response $response): bool
    {
        return app()->isLocal() && (Vite::isRunningHot() || ($response->isServerError() && config('app.debug')));
    }
}
