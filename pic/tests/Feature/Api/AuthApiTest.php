<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_standard_json_response(): void
    {
        $user = User::query()->create([
            'name' => 'Member User',
            'username' => 'member_user',
            'email' => 'member_user@example.com',
            'role' => 'member',
            'password' => '12345678',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => $user->username,
            'password' => '12345678',
            'remember' => true,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.username', 'member_user');
    }

    public function test_register_returns_standard_json_response(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New User',
            'username' => 'new_user',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.username', 'new_user');
    }

    public function test_me_returns_authenticated_user_payload(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.id', $user->id);
    }

    public function test_logout_returns_success_payload(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200);
    }
}
