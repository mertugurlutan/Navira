<?php

namespace Tests\Feature;

use Tests\TestCase;

class WebEntryTest extends TestCase
{
    public function test_web_root_login_file_route_serves_the_application_login_page(): void
    {
        $this->get('/login.html')
            ->assertOk()
            ->assertSee('Navira | Giriş')
            ->assertSee('/app/login.js', false);
    }

    public function test_old_giris_address_redirects_to_login_file_and_preserves_demo_query(): void
    {
        $this->get('/giris?demo=1')
            ->assertRedirect('/login.html?demo=1');
    }
}
