<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_react_shell_is_served_for_app_paths(): void
    {
        $this->get('/')->assertOk()->assertSee('id="app"', false);
        $this->get('/settings')->assertOk()->assertSee('id="app"', false);
    }

    public function test_guests_get_no_user_and_cannot_read_the_feed(): void
    {
        $this->getJson('/app-api/me')->assertOk()->assertJson(['user' => null]);
        $this->postJson('/app-api/feed/next')->assertUnauthorized();
        $this->getJson('/app-api/settings')->assertUnauthorized();
    }

    public function test_login_with_wrong_password_fails(): void
    {
        User::factory()->create(['email' => 'me@example.com', 'password' => 'correct horse battery']);

        $this->postJson('/app-api/login', ['email' => 'me@example.com', 'password' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_login_and_logout(): void
    {
        User::factory()->create(['email' => 'me@example.com', 'password' => 'correct horse battery']);

        $this->postJson('/app-api/login', ['email' => 'me@example.com', 'password' => 'correct horse battery'])
            ->assertOk()
            ->assertJsonPath('user.email', 'me@example.com');

        $this->assertAuthenticated();

        $this->postJson('/app-api/logout')->assertOk();
        $this->assertGuest();
    }
}
