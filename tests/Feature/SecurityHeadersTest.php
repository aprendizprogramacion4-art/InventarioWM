<?php

namespace Tests\\Feature;

use Tests\\TestCase;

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

    public function test_hsts_is_sent_only_for_secure_requests(): void
    {
        $httpResponse = $this->get('/login')->assertOk();

        $this->assertFalse($httpResponse->headers->has('Strict-Transport-Security'));

        $this->withServerVariables(['HTTPS' => 'on'])
            ->get('/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
