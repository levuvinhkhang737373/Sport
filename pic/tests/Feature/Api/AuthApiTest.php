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
            ->assertJsonPath('result.token_type', 'Bearer')
            ->assertJsonPath('result.user.username', 'member_user');

        $this->assertNotEmpty($response->json('result.access_token'));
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
            ->assertJsonPath('result.token_type', 'Bearer')
            ->assertJsonPath('result.user.username', 'new_user');

        $this->assertNotEmpty($response->json('result.access_token'));
    }

    public function test_me_returns_authenticated_user_payload(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api-test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.id', $user->id);
    }

    public function test_logout_returns_success_payload(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api-test');

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }
}
