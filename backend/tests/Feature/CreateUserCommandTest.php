<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin(): void
    {
        $this->artisan('devpilot:create-user', ['--admin' => true])
            ->expectsQuestion('Name', 'Admin')
            ->expectsQuestion('Email', 'admin@example.com')
            ->expectsQuestion('Password (min. 12 characters)', 'a-long-test-password')
            ->expectsQuestion('Repeat password', 'a-long-test-password')
            ->assertSuccessful();

        $this->assertTrue(User::where('email', 'admin@example.com')->firstOrFail()->is_admin);
    }

    public function test_short_password_is_rejected(): void
    {
        $this->artisan('devpilot:create-user')
            ->expectsQuestion('Name', 'User')
            ->expectsQuestion('Email', 'user@example.com')
            ->expectsQuestion('Password (min. 12 characters)', 'short')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'user@example.com']);
    }
}
