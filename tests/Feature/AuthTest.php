<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_normalizes_data_and_returns_the_same_profile_as_login_and_me(): void
    {
        $created = $this->postJson('/api/v1/register', $this->registrationData())->assertCreated();
        $user = User::query()->sole();
        $profile = [
            'id' => $user->id,
            'full_name' => 'Nguyễn An',
            'email' => 'an@example.test',
            'role' => 'user',
            'avatar_url' => null,
            'address' => null,
        ];
        $created->assertExactJson(['data' => $profile]);
        $this->assertTrue(Hash::check('password123', $user->password));

        $login = $this->postJson('/api/v1/login', [
            'email' => '  AN@EXAMPLE.TEST  ',
            'password' => 'password123',
        ])->assertOk()->assertJsonPath('data.user', $profile);
        $this->getJson('/api/v1/me', $this->bearerHeaders($login->json('data.token')))
            ->assertOk()
            ->assertExactJson(['data' => $profile]);

        $this->postJson('/api/v1/register', [...$this->registrationData(), 'email' => 'AN@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_credentials_must_have_valid_passwords_and_only_supported_fields(): void
    {
        $payload = $this->registrationData();

        $this->postJson('/api/v1/register', [...$payload, 'role' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
        $this->postJson('/api/v1/register', [...$payload, 'password_confirmation' => 'does-not-match'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/register', [...$payload, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        foreach ([str_repeat('ắ', 25), "password\0"] as $password) {
            $this->postJson('/api/v1/register', [...$payload, 'password' => $password, 'password_confirmation' => $password])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');
            $this->postJson('/api/v1/login', ['email' => $payload['email'], 'password' => $password])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');
        }

        $this->postJson('/api/v1/login', ['email' => $payload['email'], 'password' => 'password123', 'role' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_uses_the_same_error_for_wrong_password_and_unknown_email(): void
    {
        $user = User::factory()->create();
        $expected = ['code' => 'INVALID_CREDENTIALS', 'message' => 'Email hoặc mật khẩu không chính xác.'];

        foreach ([$user->email, 'missing@example.test'] as $email) {
            $this->postJson('/api/v1/login', ['email' => $email, 'password' => 'wrong-password'])
                ->assertUnprocessable()
                ->assertExactJson($expected);
        }
    }

    public function test_token_expires_after_thirty_days_and_expiry_is_reported_in_vietnam_time(): void
    {
        $user = User::factory()->create();
        $issuedAt = Carbon::parse('2026-11-22 05:30:15', 'UTC');
        $this->travelTo($issuedAt);

        $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_at', '22-12-2026 12:30:15');
        $token = $response->json('data.token');
        $expiresAt = $issuedAt->copy()->addDays(30);
        $this->assertTrue(PersonalAccessToken::findToken($token)->expires_at->equalTo($expiresAt));

        $this->travelTo($expiresAt->copy()->subSecond());
        $this->getJson('/api/v1/me', $this->bearerHeaders($token))->assertOk();

        $this->travelTo($expiresAt->copy()->addSecond());
        $this->getJson('/api/v1/me', $this->bearerHeaders($token))
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_logout_revokes_only_the_bearer_token_used_in_the_request(): void
    {
        $user = User::factory()->create();
        $firstToken = $user->createToken('first', ['*'], now()->addDays(30))->plainTextToken;
        $secondToken = $user->createToken('second', ['*'], now()->addDays(30))->plainTextToken;

        $this->postJson('/api/v1/logout', ['token' => $secondToken], $this->bearerHeaders($firstToken))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
        $this->postJson('/api/v1/logout', [], $this->bearerHeaders($firstToken))
            ->assertOk()
            ->assertExactJson(['data' => null]);
        $this->getJson('/api/v1/me', $this->bearerHeaders($firstToken))->assertUnauthorized();
        $this->postJson('/api/v1/logout', [], $this->bearerHeaders($firstToken))->assertUnauthorized();
        $this->getJson('/api/v1/me', $this->bearerHeaders($secondToken))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_only_invalid_credentials_count_toward_the_ten_attempt_login_limit(): void
    {
        $user = User::factory()->create(['email' => 'limit@example.test']);
        $windowStart = Carbon::parse('2026-11-22 05:30:00', 'UTC');
        $this->travelTo($windowStart);

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => []])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/v1/login', ['email' => '  LIMIT@EXAMPLE.TEST  ', 'password' => 'wrong-password'])
                ->assertUnprocessable()
                ->assertJsonPath('code', 'INVALID_CREDENTIALS');
        }

        $this->travelTo($windowStart->copy()->addSeconds(59));
        $correctCredentials = ['email' => $user->email, 'password' => 'password'];
        $this->postJson('/api/v1/login', $correctCredentials)
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After', '1');
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->travelTo($windowStart->copy()->addSeconds(61));
        $this->postJson('/api/v1/login', $correctCredentials)->assertOk();
    }

    public function test_successful_login_resets_failed_attempts_before_the_limit(): void
    {
        config(['eventhub.login_max_attempts' => 2]);
        $user = User::factory()->create();
        $wrongCredentials = ['email' => $user->email, 'password' => 'wrong-password'];
        $correctCredentials = ['email' => $user->email, 'password' => 'password'];

        $this->postJson('/api/v1/login', $wrongCredentials)->assertUnprocessable();
        $this->postJson('/api/v1/login', $correctCredentials)->assertOk();
        $this->postJson('/api/v1/login', $wrongCredentials)->assertUnprocessable();
        $this->postJson('/api/v1/login', $wrongCredentials)->assertUnprocessable();
        $this->postJson('/api/v1/login', $correctCredentials)->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_the_default_public_limit_is_shared_across_login_and_register(): void
    {
        for ($request = 1; $request <= 59; $request++) {
            $this->postJson('/api/v1/login', [])->assertUnprocessable();
        }

        $this->postJson('/api/v1/register', [])->assertUnprocessable();
        $this->postJson('/api/v1/login', [])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After');
        $this->postJson('/api/v1/register', [])->assertTooManyRequests();
    }

    public function test_the_protected_limit_is_shared_across_profile_methods_and_logout_for_the_same_user(): void
    {
        config(['eventhub.api_rate_limit_per_minute' => 3]);
        $user = User::factory()->create();
        $firstToken = $user->createToken('first', ['*'], now()->addDays(30))->plainTextToken;
        $secondToken = $user->createToken('second', ['*'], now()->addDays(30))->plainTextToken;

        $this->getJson('/api/v1/me', $this->bearerHeaders($firstToken))->assertOk();
        $this->patchJson('/api/v1/me', ['full_name' => 'Nguyễn An'], $this->bearerHeaders($secondToken))->assertOk();
        $this->post('/api/v1/me', ['full_name' => 'Nguyễn Bình'], [
            ...$this->bearerHeaders($firstToken),
            'Accept' => 'application/json',
            'Content-Type' => 'multipart/form-data',
        ])->assertOk();
        $this->postJson('/api/v1/logout', [], $this->bearerHeaders($secondToken))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->assertDatabaseCount('personal_access_tokens', 2);
    }

    private function registrationData(): array
    {
        return [
            'full_name' => '  Nguyễn An  ',
            'email' => '  AN@EXAMPLE.TEST  ',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }

    private function bearerHeaders(string $token): array
    {
        // Laravel's in-process tests otherwise reuse a guard's previously resolved user.
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }
}
