<?php

namespace Tests\Feature;

use Tests\Concerns\CreatesFixtures;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use CreatesFixtures;

    public function test_login_with_valid_credentials_returns_token(): void
    {
        $this->makeUser('customer', ['email' => 'valid@test.local']);

        $this->postJson('/api/login', ['email' => 'valid@test.local', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'valid@test.local')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['user', 'token', 'expires_at']]);
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $this->makeUser('customer', ['email' => 'valid@test.local']);

        $this->postJson('/api/login', ['email' => 'valid@test.local', 'password' => 'salah-total'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_inactive_account_cannot_login(): void
    {
        $this->makeUser('customer', ['email' => 'off@test.local', 'is_active' => false]);

        $this->postJson('/api/login', ['email' => 'off@test.local', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_request_without_token_returns_json_401(): void
    {
        $this->getJson('/api/user')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Belum login atau token tidak valid.']);
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'x@test.local', 'password' => 'salah']);
        }

        $this->postJson('/api/login', ['email' => 'x@test.local', 'password' => 'salah'])
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Terlalu banyak permintaan. Coba lagi sebentar.']);
    }

    public function test_register_always_creates_a_customer(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Pendaftar',
            'email' => 'baru@test.local',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'role' => 'admin', // sengaja dikirim: harus diabaikan
        ])->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'baru@test.local', 'role' => 'customer']);
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->makeUser('customer')->createToken('uji')->plainTextToken;

        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_deactivated_user_with_valid_token_is_blocked(): void
    {
        $user = $this->makeUser('customer');
        $token = $user->createToken('uji')->plainTextToken;

        $user->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('message', 'Akunmu dinonaktifkan. Hubungi admin.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}