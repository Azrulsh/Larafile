<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_redirects_to_admin_home()
    {
        $response = $this->get('/');

        $response->assertStatus(302);
        $response->assertRedirect('/admin/home');
    }

    public function test_guest_is_redirected_to_login_from_admin_home()
    {
        $this->get('/admin/home')->assertRedirect(route('auth.login'));
    }
}
