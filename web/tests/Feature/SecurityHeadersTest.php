<?php

namespace Tests\Feature;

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
}
