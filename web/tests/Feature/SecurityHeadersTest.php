<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_web_and_api_responses_carry_the_security_headers(): void
    {
        foreach ([$this->get('/login'), $this->getJson('/api/v1/auth/me'), $this->get('/up')] as $response) {
            $response
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
                ->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    /** Yetkisiz betik calismaz: satir ici betikler her yanitta degisen nonce ister. */
    public function test_pages_carry_a_content_security_policy_with_a_fresh_nonce(): void
    {
        $nonces = [];

        foreach (range(1, 2) as $_) {
            $response = $this->get('/login')->assertOk();
            $policy = $response->headers->get('Content-Security-Policy');

            $this->assertStringContainsString("object-src 'none'", $policy);
            $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
            $this->assertSame(1, preg_match("/'nonce-([^']+)'/", $policy, $match));

            preg_match_all('/<script(?![^>]*nonce="'.preg_quote($match[1], '/').'")[^>]*>/', $response->getContent(), $unsigned);
            $this->assertSame([], $unsigned[0]);
            $nonces[] = $match[1];
        }

        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    public function test_forwarded_headers_are_trusted_only_from_the_configured_proxy(): void
    {
        Route::get('/_vekil', fn (Request $request) => [$request->ip(), $request->isSecure()]);

        $headers = ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'];

        // Ayar yoksa herkes sahte IP gonderebilecegi icin basliklar yok sayilir.
        config(['trustedproxy.proxies' => null]);
        $this->get('/_vekil', $headers)->assertExactJson(['127.0.0.1', false]);

        config(['trustedproxy.proxies' => '10.0.0.5, 127.0.0.1']);
        $this->get('/_vekil', $headers)->assertExactJson(['203.0.113.9', true]);
    }
}
