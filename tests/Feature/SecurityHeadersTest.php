<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_web_responses_include_baseline_security_headers(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');
    }


    public function test_untrusted_forwarded_https_header_does_not_enable_hsts(): void
    {
        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.25',
            'HTTPS' => 'off',
            'SERVER_PORT' => 80,
        ])
            ->withHeaders([
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'attacker.example',
            ])
            ->get('http://inventariowm.test/login')
            ->assertOk();

        $this->assertFalse(
            $response->headers->has('Strict-Transport-Security'),
            'Una cabecera reenviada por un origen no confiable no debe activar HSTS.'
        );
    }

    public function test_hsts_is_sent_only_for_secure_requests(): void
    {
        $httpResponse = $this->get('/login')->assertOk();

        $this->assertFalse($httpResponse->headers->has('Strict-Transport-Security'));

        $this->get('https://inventariowm.test/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
