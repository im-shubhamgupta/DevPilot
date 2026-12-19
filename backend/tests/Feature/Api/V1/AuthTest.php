<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Stateful (cookie) requests, like the real frontend.
        $this->withHeader('Origin', 'http://localhost:3000')->withHeader('Referer', 'http://localhost:3000/login');
    }

    public function test_health_is_public(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('data.status', 'ok');
    }

    public function test_user_can_log_in_and_see_themselves(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('data.password');

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_user_can_log_in_with_mobile_number(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);
        $user->forceFill(['mobile' => '+919876543210'])->save();

        // Spaces and dashes typed by the user are ignored.
        $this->postJson('/api/v1/auth/login', ['login' => '+91 98765-43210', 'password' => 'correct-horse-battery'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_wrong_password_with_mobile_number_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);
        $user->forceFill(['mobile' => '9876543210'])->save();

        $this->postJson('/api/v1/auth/login', ['login' => '9876543210', 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonPath('errors.login.0', 'These credentials do not match our records.');
    }

    public function test_invalid_login_value_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', ['login' => 'not-an-email-or-phone', 'password' => 'whatever'])
            ->assertStatus(422)
            ->assertJsonPath('errors.login.0', 'Enter a valid email address or mobile number.');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'wrong']);
        }

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'wrong'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }

    public function test_guests_cannot_access_protected_routes(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/projects')->assertUnauthorized();
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
    }
}
