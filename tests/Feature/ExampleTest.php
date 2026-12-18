<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_password_change_rejects_requests_without_csrf_proof(): void
    {
        // Laravel normally bypasses CSRF validation while running PHPUnit.
        $this->app->instance('env', 'csrf-testing');
        $this->patch('/change_password')->assertStatus(419);
        $this->withSession(['_token' => 'csrf-test-token'])
            ->patch('/change_password', ['_token' => 'csrf-test-token'])
            ->assertRedirect(route('auth.login'));
    }

    public function test_root_redirects_to_admin_home()
    {
        $response = $this->get('/');

        $response->assertStatus(302);
        $response->assertRedirect('/admin/home');
    }

    public function test_all_admin_routes_require_authentication(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin/')) {
                $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            }
        }

        $this->getJson('/admin/payments')->assertUnauthorized();
        $this->postJson('/admin/spatie/media/upload')->assertUnauthorized();
        $this->deleteJson('/admin/files/1')->assertUnauthorized();
    }

    public function test_guest_is_redirected_to_login_from_admin_home()
    {
        $this->get('/admin/home')->assertRedirect(route('auth.login'));
    }

    public function test_authentication_routes_have_unique_names_and_correct_destinations()
    {
        $names = [];
        foreach (app('router')->getRoutes() as $route) {
            if ($route->getName() !== null) {
                $names[] = $route->getName();
            }
        }
        $this->assertSame($names, array_values(array_unique($names)));
        $this->assertSame(url('password/reset'), route('auth.password.reset'));
        $this->assertSame(url('password/email'), route('password.email'));
        $this->assertSame(url('password/reset/example'), route('password.reset', 'example'));
        $this->assertSame(url('password/reset'), route('password.update'));
    }
}
