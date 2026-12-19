<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Stateful (cookie) requests, like the real frontend.
        $this->withHeader('Origin', 'http://localhost:3000')->withHeader('Referer', 'http://localhost:3000/login');
    }

    public function test_successful_login_is_logged(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);

        $this->withHeader('User-Agent', 'TestBrowser/1.0')
            ->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'correct-horse-battery'])
            ->assertOk();

        $log = LoginLog::query()->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(LoginLog::STATUS_SUCCESS, $log->status);
        $this->assertSame('TestBrowser/1.0', $log->user_agent);
        $this->assertNotNull($log->ip_address);
        $this->assertNull($log->logged_out_at);
    }

    public function test_failed_login_is_logged_without_the_password(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);

        $this->postJson('/api/v1/auth/login', ['login' => strtoupper($user->email), 'password' => 'wrong-secret'])
            ->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['login' => 'nobody@example.com', 'password' => 'wrong-secret'])
            ->assertStatus(422);

        $logs = LoginLog::query()->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([LoginLog::STATUS_FAILED, LoginLog::STATUS_FAILED], $logs->pluck('status')->all());
        $this->assertSame($user->id, $logs[0]->user_id);
        $this->assertNull($logs[1]->user_id);
        $this->assertSame('nobody@example.com', $logs[1]->email);
        $this->assertStringNotContainsString('wrong-secret', json_encode($logs->toArray()));
    }

    public function test_activity_and_logout_give_the_session_duration(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['password' => 'correct-horse-battery']);
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'correct-horse-battery'])->assertOk();

        $this->travel(10)->minutes();
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->assertSame(600, LoginLog::query()->sole()->durationSeconds());

        $this->travel(5)->minutes();
        $this->postJson('/api/v1/auth/logout')->assertNoContent();

        $log = LoginLog::query()->sole();
        $this->assertNotNull($log->logged_out_at);
        $this->assertSame(900, $log->durationSeconds());
    }

    public function test_activity_is_written_at_most_once_a_minute(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['password' => 'correct-horse-battery']);
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'correct-horse-battery'])->assertOk();
        $loggedIn = LoginLog::query()->sole()->last_activity_at;

        $this->travel(30)->seconds();
        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertEquals($loggedIn, LoginLog::query()->sole()->last_activity_at);
    }

    public function test_admin_can_list_login_logs(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-battery']);
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'wrong'])->assertStatus(422);

        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/login-logs?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', $user->email)
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.duration_seconds', null);
    }

    public function test_normal_user_cannot_list_login_logs(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/admin/login-logs')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_invalid_filter_is_rejected(): void
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        $this->actingAs($admin)->getJson('/api/v1/admin/login-logs?status=bogus')->assertStatus(422);
    }
}
