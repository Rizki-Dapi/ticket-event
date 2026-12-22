<?php

use App\Enums\RoleEnum;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

/*
|--------------------------------------------------------------------------
| Helpers (prefixed with "auth" so they never clash with other test files)
|--------------------------------------------------------------------------
*/

if (! function_exists('seedRoles')) {
    function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(['name' => $role->value]);
        }
    }
}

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

/** Reads the 6 digit OTP out of the last e-mail sent through the "array" mailer. */
function authLatestOtp(): string
{
    $sent = Mail::mailer()->getSymfonyTransport()->messages()->last();

    preg_match('/OTP code(?: is)?: (\d{6})/', $sent->toString(), $matches);

    return $matches[1] ?? '';
}

function authLogin(User $user, string $password = 'password', ?string $deviceToken = null)
{
    return test()->postJson('/api/auth/login', array_filter([
        'email' => $user->email,
        'password' => $password,
        'device_token' => $deviceToken,
    ]));
}

const AUTH_USER_STRUCTURE = ['id', 'name', 'email', 'roles', 'created_at'];

/*
|--------------------------------------------------------------------------
| Register
|--------------------------------------------------------------------------
*/

it('registers a customer and sends a verification OTP', function () {
    seedRoles();

    $response = $this->postJson('/api/auth/register', authRegisterPayload())
        ->assertCreated()
        ->assertJsonStructure(['message', 'data' => ['status', 'verification_token']])
        ->assertJsonPath('data.status', 'verification_required');

    expect($response->json('data.verification_token'))->toHaveLength(64);

    $user = User::where('email', 'new.user@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->role->name->value)->toBe('customer')
        ->and($user->password)->not->toBe('Password#123')
        ->and(Hash::check('Password#123', $user->password))->toBeTrue()
        ->and(authLatestOtp())->toMatch('/^\d{6}$/');
});

it('never returns the password when registering', function () {
    seedRoles();

    $this->postJson('/api/auth/register', authRegisterPayload())
        ->assertCreated()
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.user');
});

it('rejects registration with missing fields', function () {
    $this->postJson('/api/auth/register', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['name', 'email', 'phone', 'password']]);
});

it('rejects registration with a duplicate email or phone', function () {
    seedRoles();
    $existing = User::factory()->create();

    $this->postJson('/api/auth/register', authRegisterPayload(['email' => $existing->email]))
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['email']]);

    $this->postJson('/api/auth/register', authRegisterPayload(['phone' => $existing->phone]))
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['phone']]);
});

it('rejects a weak or unconfirmed password', function () {
    seedRoles();

    $this->postJson('/api/auth/register', authRegisterPayload([
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ]))->assertStatus(422)->assertJsonStructure(['message' => ['password']]);

    $this->postJson('/api/auth/register', authRegisterPayload([
        'password_confirmation' => 'Different#123',
    ]))->assertStatus(422)->assertJsonStructure(['message' => ['password']]);
});

/*
|--------------------------------------------------------------------------
| Login + OTP
|--------------------------------------------------------------------------
*/

it('asks for an OTP when logging in from an unknown device', function () {
    $user = User::factory()->create();

    authLogin($user)
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['status', 'verification_token']])
        ->assertJsonPath('data.status', 'verification_required')
        ->assertJsonMissingPath('data.access_token');

    expect(authLatestOtp())->toMatch('/^\d{6}$/');
});

it('completes the OTP login and returns the token, user and device token', function () {
    $user = User::factory()->create();

    $login = authLogin($user)->assertOk();

    $verify = $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => $login->json('data.verification_token'),
        'otp' => authLatestOtp(),
    ])
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'data' => [
                'user' => AUTH_USER_STRUCTURE,
                'access_token',
                'token_type',
                'device_token',
            ],
        ])
        ->assertJsonPath('data.token_type', 'bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.email', $user->email)
        ->assertJsonPath('data.user.roles', 'customer')
        ->assertJsonMissingPath('data.user.password');

    $this->withHeaders([
        'Authorization' => 'Bearer '.$verify->json('data.access_token'),
        'Accept' => 'application/json',
    ])->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
});

it('skips the OTP when a trusted device token is sent', function () {
    $user = User::factory()->create();

    $login = authLogin($user)->assertOk();
    $deviceToken = $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => $login->json('data.verification_token'),
        'otp' => authLatestOtp(),
    ])->assertOk()->json('data.device_token');

    authLogin($user, deviceToken: $deviceToken)
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['user' => AUTH_USER_STRUCTURE, 'access_token', 'token_type']])
        ->assertJsonMissingPath('data.verification_token');
});

it('ignores an unknown device token and asks for an OTP again', function () {
    $user = User::factory()->create();

    authLogin($user, deviceToken: 'not-a-real-device-token')
        ->assertOk()
        ->assertJsonPath('data.status', 'verification_required');
});

it('rejects a wrong password and an unknown email', function () {
    $user = User::factory()->create();

    authLogin($user, 'wrong-password')
        ->assertUnauthorized()
        ->assertJsonStructure(['error', 'message']);

    $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'password'])
        ->assertUnauthorized();
});

it('validates the login payload', function () {
    $this->postJson('/api/auth/login', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['email', 'password']]);
});

it('makes the user wait before requesting another login OTP', function () {
    $user = User::factory()->create();

    authLogin($user)->assertOk();

    authLogin($user)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Please wait before requesting another OTP.');
});

it('rejects a wrong OTP and an unknown verification token', function () {
    $user = User::factory()->create();
    $login = authLogin($user)->assertOk();

    $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => $login->json('data.verification_token'),
        'otp' => authLatestOtp() === '000000' ? '111111' : '000000',
    ])->assertUnauthorized();

    $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => str_repeat('a', 64),
        'otp' => '123456',
    ])->assertUnauthorized();
});

it('validates the OTP format', function () {
    $this->postJson('/api/auth/login/verify-otp', ['verification_token' => 'abc', 'otp' => '12'])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['otp']]);

    $this->postJson('/api/auth/login/verify-otp', [])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['verification_token', 'otp']]);
});

it('locks the verification after five wrong OTP attempts', function () {
    $user = User::factory()->create();
    $login = authLogin($user)->assertOk();
    $token = $login->json('data.verification_token');
    $correct = authLatestOtp();
    $wrong = $correct === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/auth/login/verify-otp', [
            'verification_token' => $token,
            'otp' => $wrong,
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/login/verify-otp', [
        'verification_token' => $token,
        'otp' => $correct,
    ])->assertUnauthorized();
});

/*
|--------------------------------------------------------------------------
| Me / logout / refresh
|--------------------------------------------------------------------------
*/

it('returns the logged in user', function () {
    $user = User::factory()->organizer()->create();

    actingAsApi($user)->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['user' => AUTH_USER_STRUCTURE]])
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.name', $user->name)
        ->assertJsonPath('data.user.roles', 'organizer')
        ->assertJsonMissingPath('data.user.password');
});

it('requires a token for protected auth endpoints', function () {
    $this->getJson('/api/auth/me')->assertUnauthorized();
    $this->postJson('/api/auth/logout')->assertUnauthorized();
    $this->postJson('/api/auth/refresh')->assertUnauthorized();
    $this->deleteJson('/api/auth/account')->assertUnauthorized();
});

it('rejects an invalid token', function () {
    $this->withHeaders(['Authorization' => 'Bearer not.a.token', 'Accept' => 'application/json'])
        ->getJson('/api/auth/me')
        ->assertUnauthorized();
});

it('logs out and blacklists the token', function () {
    $user = User::factory()->create();
    $headers = bearer($user);

    $this->withHeaders($headers)->postJson('/api/auth/logout')
        ->assertOk()
        ->assertJsonPath('message', 'logout successfully');

    $this->withHeaders($headers)->getJson('/api/auth/me')->assertUnauthorized();
});

it('refreshes the token', function () {
    $user = User::factory()->create();

    $response = actingAsApi($user)->postJson('/api/auth/refresh')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['user' => AUTH_USER_STRUCTURE, 'access_token', 'token_type']])
        ->assertJsonPath('data.token_type', 'bearer');

    $this->withHeaders([
        'Authorization' => 'Bearer '.$response->json('data.access_token'),
        'Accept' => 'application/json',
    ])->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
});

/*
|--------------------------------------------------------------------------
| Forgot / reset password
|--------------------------------------------------------------------------
*/

it('sends a password reset link', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->postJson('/api/auth/forgot-password', ['email' => $user->email])
        ->assertOk()
        ->assertJsonStructure(['message'])
        ->assertJsonPath('message', 'send link password reset successfully');

    Notification::assertSentTo($user, ResetPassword::class);
});

it('does not reveal whether an email is registered', function () {
    Notification::fake();

    $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

    Notification::assertNothingSent();
});

it('validates the forgot password email', function () {
    $this->postJson('/api/auth/forgot-password', ['email' => 'not-an-email'])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['email']]);
});

it('resets the password with a valid token', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/reset-password', [
        'email' => $user->email,
        'token' => Password::createToken($user),
        'password' => 'NewPass#456',
        'password_confirmation' => 'NewPass#456',
    ])
        ->assertOk()
        ->assertJsonPath('message', 'updated password successfully');

    expect(Hash::check('NewPass#456', $user->fresh()->password))->toBeTrue();
});

it('rejects an invalid reset token and keeps the old password', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/reset-password', [
        'email' => $user->email,
        'token' => 'invalid-token',
        'password' => 'NewPass#456',
        'password_confirmation' => 'NewPass#456',
    ])->assertUnauthorized();

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('rejects a weak password when resetting', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/reset-password', [
        'email' => $user->email,
        'token' => Password::createToken($user),
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ])->assertStatus(422)->assertJsonStructure(['message' => ['password']]);
});

/*
|--------------------------------------------------------------------------
| E-mail verification
|--------------------------------------------------------------------------
*/

function authVerificationUrl(User $user, ?string $hash = null): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => $hash ?? sha1($user->email),
    ]);
}

it('verifies an e-mail through the signed link', function () {
    $user = User::factory()->unverified()->create();

    $this->getJson(authVerificationUrl($user))
        ->assertOk()
        ->assertJsonPath('message', 'Email verified successfully');

    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

it('reports an e-mail that is already verified', function () {
    $user = User::factory()->create();

    $this->getJson(authVerificationUrl($user))
        ->assertOk()
        ->assertJsonPath('message', 'Email already verified');
});

it('rejects a verification link with a wrong hash or without a signature', function () {
    $user = User::factory()->unverified()->create();

    $this->getJson(authVerificationUrl($user, 'wrong-hash'))->assertForbidden();
    $this->getJson("/api/auth/email/verify/{$user->id}/".sha1($user->email))->assertForbidden();

    expect($user->fresh()->email_verified_at)->toBeNull();
});

it('resends the verification e-mail to an unverified user', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    actingAsApi($user)->postJson('/api/auth/email/resend')
        ->assertOk()
        ->assertJsonPath('message', 'Verification link sent');

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('does not resend the verification e-mail to a verified user', function () {
    Notification::fake();
    $user = User::factory()->create();

    actingAsApi($user)->postJson('/api/auth/email/resend')
        ->assertOk()
        ->assertJsonPath('message', 'Email already verified');

    Notification::assertNothingSent();
});

/*
|--------------------------------------------------------------------------
| Delete account
|--------------------------------------------------------------------------
*/

it('deletes the own account', function () {
    $user = User::factory()->create();

    actingAsApi($user)->deleteJson('/api/auth/account')
        ->assertOk()
        ->assertJsonPath('message', 'delete account successfully');

    $this->assertSoftDeleted('users', ['id' => $user->id]);
});
