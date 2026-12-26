<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery';

    protected function setUp(): void
    {
        parent::setUp();
        // Stateful (cookie + session) requests, like the real frontend.
        $this->withHeader('Origin', 'http://localhost:3000')->withHeader('Referer', 'http://localhost:3000/settings');
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['password' => self::PASSWORD]);
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    public function test_admin_sees_live_versions(): void
    {
        $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.laravel', app()->version())
            ->assertJsonPath('data.php', PHP_VERSION)
            ->assertJsonPath('data.unlocked_until', null)
            ->assertJsonStructure(['data' => ['database' => ['engine', 'version'], 'environment', 'debug', 'timezone']]);
    }

    public function test_normal_user_cannot_see_settings(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->actingAs($user)->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/admin/settings/confidential')->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])->assertForbidden();
    }

    public function test_guest_cannot_see_settings(): void
    {
        $this->getJson('/api/v1/admin/settings')->assertUnauthorized();
    }

    public function test_confidential_values_need_the_password(): void
    {
        $this->actingAs($this->admin())
            ->getJson('/api/v1/admin/settings/confidential')
            ->assertForbidden()
            ->assertJsonPath('code', 'SETTINGS_LOCKED')
            ->assertJsonMissingPath('data');
    }

    public function test_correct_password_unlocks_for_a_limited_time(): void
    {
        $this->freezeSecond();
        $this->actingAs($this->admin());

        $this->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.unlocked_until', now()->addMinutes(5)->toIso8601String());

        $response = $this->getJson('/api/v1/admin/settings/confidential')
            ->assertOk()
            ->assertJsonPath('data.paths.application', base_path())
            ->assertJsonStructure(['data' => ['database' => ['host', 'port', 'name', 'username'], 'paths']]);

        // Passwords and keys are never returned.
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('password', strtolower($body));
        $this->assertStringNotContainsString((string) config('app.key'), $body);

        $this->travel(5)->minutes();
        $this->travel(1)->seconds();
        $this->getJson('/api/v1/admin/settings/confidential')->assertJsonPath('code', 'SETTINGS_LOCKED');
    }

    public function test_lock_hides_the_values_again(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])->assertOk();

        $this->postJson('/api/v1/admin/settings/lock')->assertNoContent();

        $this->getJson('/api/v1/admin/settings/confidential')->assertForbidden();
    }

    public function test_wrong_password_is_rejected_and_blocked_after_five_tries(): void
    {
        $this->actingAs($this->admin());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/admin/settings/unlock', ['password' => 'wrong'])
                ->assertStatus(422)
                ->assertJsonPath('errors.password.0', 'The password is incorrect.');
        }

        // Even the right password is refused while blocked.
        $this->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_ATTEMPTS')
            ->assertHeader('Retry-After');

        $this->travel(16)->minutes();
        $this->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])->assertOk();
    }

    public function test_unlock_attempts_are_audited_without_the_password(): void
    {
        $admin = $this->admin();
        $channel = Mockery::mock();
        $channel->shouldReceive('info')->twice()->withArgs(function (string $message, array $context) use ($admin): bool {
            return $message === 'settings.unlock'
                && $context['user_id'] === $admin->id
                && in_array($context['result'], ['failed', 'success'], true)
                && ! str_contains(json_encode($context), 'wrong-secret')
                && ! str_contains(json_encode($context), self::PASSWORD);
        });
        Log::partialMock()->shouldReceive('channel')->with('audit')->andReturn($channel);

        $this->actingAs($admin);
        $this->postJson('/api/v1/admin/settings/unlock', ['password' => 'wrong-secret'])->assertStatus(422);
        $this->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])->assertOk();
    }

    public function test_unlock_without_a_browser_session_is_refused(): void
    {
        // No Origin header: not a stateful frontend request, so there is no session.
        $this->withHeaders(['Origin' => '', 'Referer' => ''])
            ->actingAs($this->admin())
            ->postJson('/api/v1/admin/settings/unlock', ['password' => self::PASSWORD])
            ->assertStatus(400)
            ->assertJsonPath('code', 'SESSION_REQUIRED');
    }

    public function test_password_is_required(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/settings/unlock', [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }
}
