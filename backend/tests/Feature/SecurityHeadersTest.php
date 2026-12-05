<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_security_headers_are_present_on_application_responses(): void
    {
        $this->get('/up')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Content-Security-Policy', config('security.csp'));
    }

    public function test_hsts_is_sent_only_for_secure_requests(): void
    {
        $this->get('/up')->assertOk()->assertHeaderMissing('Strict-Transport-Security');

        $this->withServerVariables(['HTTPS' => 'on'])
            ->get('/up')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_nginx_static_file_policy_matches_laravel_csp(): void
    {
        $nginx = file_get_contents(base_path('../deploy/nginx-security-headers.conf'));

        $this->assertIsString($nginx);
        $this->assertStringContainsString(config('security.csp'), $nginx);
    }
}
