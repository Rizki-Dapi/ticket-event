<?php

use App\Enums\RoleEnum;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
| Register -> verify OTP -> logged in (no separate login call).
| Helpers are guarded so this file also works when run on its own.
*/

if (! function_exists('seedRoles')) {
    function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(['name' => $role->value]);
        }
    }
}

if (! function_exists('authRegisterPayload')) {
    function authRegisterPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New User',
            'email' => 'new.user@example.com',
            'phone' => '081234567890',
            'password' => 'Password#123',
            'password_confirmation' => 'Password#123',
        ], $overrides);
    }
}

if (! function_exists('authLatestOtp')) {
    function authLatestOtp(): string
    {
        $sent = Mail::mailer()->getSymfonyTransport()->messages()->last();

        preg_match('/OTP code(?: is)?: (\d{6})/', $sent->toString(), $matches);

        return $matches[1] ?? '';
    }
}

if (! defined('REGISTRATION_USER_STRUCTURE')) {
    define('REGISTRATION_USER_STRUCTURE', ['id', 'name', 'email', 'roles', 'created_at']);
}

function registrationRegister(array $overrides = []): string
{
    return test()->postJson('/api/auth/register', authRegisterPayload($overrides))
        ->assertCreated()
        ->json('data.verification_token');
}

it('leaves the new user unverified and does not log them in', function () {
    seedRoles();

    test()->postJson('/api/auth/register', authRegisterPayload())
        ->assertCreated()
        ->assertJsonMissingPath('data.access_token')
        ->assertJsonMissingPath('data.device_token');

    expect(User::where('email', 'new.user@example.com')->firstOrFail()->email_verified_at)->toBeNull();
});

it('verifies the registration OTP and logs the user in', function () {
    seedRoles();
    $token = registrationRegister();

    $response = $this->postJson('/api/auth/register/verify-otp', [
        'verification_token' => $token,
        'otp' => authLatestOtp(),
    ])
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'data' => ['user' => REGISTRATION_USER_STRUCTURE, 'access_token', 'token_type', 'device_token'],
        ])
        ->assertJsonPath('message', 'registration verified successfully')
        ->assertJsonPath('data.token_type', 'bearer')
        ->assertJsonPath('data.user.email', 'new.user@example.com')
        ->assertJsonPath('data.user.roles', 'customer')
        ->assertJsonMissingPath('data.user.password');

    expect(User::where('email', 'new.user@example.com')->firstOrFail()->email_verified_at)->not->toBeNull();

    $this->withHeaders([
        'Authorization' => 'Bearer ' . $response->json('data.access_token'),
        'Accept' => 'application/json',
    ])->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.user.email', 'new.user@example.com');
});

it('trusts the device after registering so the next login needs no OTP', function () {
    seedRoles();
    $token = registrationRegister();

    $deviceToken = $this->postJson('/api/auth/register/verify-otp', [
        'verification_token' => $token,
        'otp' => authLatestOtp(),
    ])->assertOk()->json('data.device_token');

    $this->postJson('/api/auth/login', [
        'email' => 'new.user@example.com',
        'password' => 'Password#123',
        'device_token' => $deviceToken,
    ])
        ->assertOk()
        ->assertJsonStructure(['data' => ['access_token']])
        ->assertJsonMissingPath('data.verification_token');
});

it('asks for an OTP on login from a device that was not trusted at registration', function () {
    seedRoles();
    $token = registrationRegister();

    $this->postJson('/api/auth/register/verify-otp', [
        'verification_token' => $token,
        'otp' => authLatestOtp(),
    ])->assertOk();

    $this->postJson('/api/auth/login', [
        'email' => 'new.user@example.com',
        'password' => 'Password#123',
    ])->assertOk()->assertJsonPath('data.status', 'verification_required');
});

it('rejects a wrong registration OTP and keeps the user unverified', function () {
    seedRoles();
    $token = registrationRegister();
    $correct = authLatestOtp();

    $this->postJson('/api/auth/register/verify-otp', [
        'verification_token' => $token,
        'otp' => $correct === '000000' ? '111111' : '000000',
    ])->assertUnauthorized();

    expect(User::where('email', 'new.user@example.com')->firstOrFail()->email_verified_at)->toBeNull();
});

it('rejects an unknown or already used verification token', function () {
    seedRoles();
    $token = registrationRegister();
    $otp = authLatestOtp();

    $this->postJson('/api/auth/register/verify-otp', [
        'verification_token' => str_repeat('a', 64),
        'otp' => $otp,
    ])->assertUnauthorized();

    $this->postJson('/api/auth/register/verify-otp', ['verification_token' => $token, 'otp' => $otp])->assertOk();
    $this->postJson('/api/auth/register/verify-otp', ['verification_token' => $token, 'otp' => $otp])->assertUnauthorized();
});

it('validates the registration OTP payload', function () {
    $this->postJson('/api/auth/register/verify-otp', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['verification_token', 'otp']]);

    $this->postJson('/api/auth/register/verify-otp', ['verification_token' => 'abc', 'otp' => '12'])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['otp']]);
});

it('locks the registration verification after five wrong OTP attempts', function () {
    seedRoles();
    $token = registrationRegister();
    $correct = authLatestOtp();
    $wrong = $correct === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/auth/register/verify-otp', ['verification_token' => $token, 'otp' => $wrong])
            ->assertUnauthorized();
    }

    $this->postJson('/api/auth/register/verify-otp', ['verification_token' => $token, 'otp' => $correct])
        ->assertUnauthorized();

    expect(User::where('email', 'new.user@example.com')->firstOrFail()->email_verified_at)->toBeNull();
});

it('does not accept a registration token on the login OTP endpoint, nor the other way round', function () {
    seedRoles();

    $registrationToken = registrationRegister();
    $registrationOtp = authLatestOtp();

    $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => $registrationToken,
        'otp' => $registrationOtp,
    ])->assertUnauthorized();

    $existing = User::factory()->create();
    $loginToken = test()->postJson('/api/auth/login', ['email' => $existing->email, 'password' => 'password'])
        ->assertOk()->json('data.verification_token');

    $this->postJson('/api/auth/register/verify-otp', [
        'verification_token' => $loginToken,
        'otp' => authLatestOtp(),
    ])->assertUnauthorized();
});

it('also verifies the e-mail when an unverified user finishes the login OTP', function () {
    $user = User::factory()->unverified()->create();

    $loginToken = test()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()->json('data.verification_token');

    $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => $loginToken,
        'otp' => authLatestOtp(),
    ])->assertOk();

    expect($user->fresh()->email_verified_at)->not->toBeNull();
});
