<?php

use App\Models\User;
use App\Modules\Softphone\Actions\SignInSoftphone;
use App\Modules\Softphone\Models\SoftphoneEvent;
use App\Modules\Softphone\SoftphoneEvents;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Models\ApiToken;
use App\Modules\Tenancy\Models\Tenant;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * @return array<string, mixed>
 */
function softphoneLogin(User $user, array $overrides = []): array
{
    return ['email' => $user->email, 'password' => 'password', 'device_name' => 'Samsung SM-S731B', ...$overrides];
}

it('signs a member of one tenant in with a token that only works for the softphone in that tenant', function () {
    $user = User::factory()->create(['name' => 'Somchai']);
    $tenant = Tenant::factory()->withMember($user)->create(['name' => 'Demo 2']);

    $response = $this->withHeader('X-Correlation-ID', 'c0ffee00-0000-4000-8000-000000000001')
        ->postJson('/api/v1/softphone/auth/login', softphoneLogin($user))
        ->assertOk()
        ->assertHeader('X-Correlation-ID', 'c0ffee00-0000-4000-8000-000000000001')
        ->assertJsonPath('user', ['id' => (string) $user->id, 'name' => 'Somchai', 'email' => $user->email])
        ->assertJsonPath('tenant', ['id' => $tenant->id, 'slug' => $tenant->slug, 'name' => 'Demo 2']);

    $token = ApiToken::query()->sole();
    expect($token->abilities)->toBe([SignInSoftphone::ABILITY])
        ->and($token->tenant_id)->toBe($tenant->id)
        ->and($token->name)->toBe('Samsung SM-S731B')
        ->and($response->json('token'))->toBeString()->not->toBeEmpty();

    $event = SoftphoneEvent::query()->sole();
    expect($event->event)->toBe(SoftphoneEvents::LOGIN)
        ->and($event->tenant_id)->toBe($tenant->id)
        ->and($event->correlation_id)->toBe('c0ffee00-0000-4000-8000-000000000001')
        ->and(json_encode($event->toArray()))->not->toContain($response->json('token'))->not->toContain('password');
});

it('refuses a wrong password with the error envelope and records the attempt', function () {
    $user = User::factory()->create();
    Tenant::factory()->withMember($user)->create();

    $response = $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['password' => 'wrong-password']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'invalid_credentials')
        ->assertJsonStructure(['error' => ['code', 'message'], 'correlation_id']);

    expect($response->json('correlation_id'))->toBe($response->headers->get('X-Correlation-ID'))
        ->and(ApiToken::query()->count())->toBe(0)
        ->and(SoftphoneEvent::query()->sole()->only('event', 'context'))->toBe(['event' => SoftphoneEvents::LOGIN_FAILED, 'context' => ['email' => $user->email, 'reason' => 'invalid_credentials']]);

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['email' => 'nobody@example.com']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'invalid_credentials');
});

it('asks which tenant when the person belongs to several', function () {
    $user = User::factory()->create();
    $beta = Tenant::factory()->withMember($user)->create(['name' => 'Beta']);
    $alpha = Tenant::factory()->withMember($user, TenantRole::Admin)->create(['name' => 'Alpha']);

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user))
        ->assertConflict()
        ->assertJsonPath('error.code', 'tenant_required')
        ->assertJsonPath('tenants', [['slug' => $alpha->slug, 'name' => 'Alpha'], ['slug' => $beta->slug, 'name' => 'Beta']]);

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['tenant' => 'not-mine']))
        ->assertConflict()
        ->assertJsonPath('error.code', 'tenant_required');

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['tenant' => $beta->slug]))
        ->assertOk()
        ->assertJsonPath('tenant.slug', $beta->slug);

    expect(ApiToken::query()->sole()->tenant_id)->toBe($beta->id);
});

it('refuses people who belong to no tenant, are unverified or whose tenant is suspended', function () {
    $loner = User::factory()->create();
    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($loner))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'no_tenant_membership');

    $unverified = User::factory()->unverified()->create();
    Tenant::factory()->withMember($unverified)->create();
    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($unverified))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'email_not_verified');

    $suspended = User::factory()->create();
    Tenant::factory()->suspended()->withMember($suspended)->create();
    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($suspended))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'tenant_suspended');

    expect(ApiToken::query()->count())->toBe(0);
});

it('asks for the two-factor code and accepts an authenticator or a recovery code', function () {
    $user = User::factory()->withTwoFactor()->create();
    Tenant::factory()->withMember($user)->create();
    $this->mock(TwoFactorAuthenticationProvider::class)
        ->shouldReceive('verify')
        ->andReturnUsing(fn (string $secret, string $code): bool => $secret === 'secret' && $code === '123456');

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user))
        ->assertConflict()
        ->assertJsonPath('error.code', 'two_factor_required');

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['code' => '000000']))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('errors.code.0', 'The code is not valid.');

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['code' => '123456']))->assertOk();

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['code' => 'recovery-code-1']))->assertOk();
    expect($user->fresh()->recoveryCodes())->not->toContain('recovery-code-1');

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['code' => 'recovery-code-1']))->assertUnprocessable();

    expect(ApiToken::query()->count())->toBe(2);
});

it('answers invalid input with validation_failed and Laravel errors', function () {
    $this->postJson('/api/v1/softphone/auth/login', ['email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors(['email', 'password', 'device_name']);
});

it('slows down repeated sign-in attempts', function () {
    $user = User::factory()->create();
    Tenant::factory()->withMember($user)->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user, ['password' => 'wrong-password']))->assertUnauthorized();
    }

    $this->postJson('/api/v1/softphone/auth/login', softphoneLogin($user))
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'too_many_requests')
        ->assertHeader('Retry-After');
});

it('tells who is signed in and signs out by deleting the token', function () {
    $client = softphoneClient(TenantRole::Admin);

    $this->withToken($client['token'])
        ->getJson('/api/v1/softphone/me')
        ->assertOk()
        ->assertJsonPath('user.id', (string) $client['user']->id)
        ->assertJsonPath('tenant.id', $client['tenant']->id)
        ->assertJsonPath('role', 'admin');

    $this->withToken($client['token'])->postJson('/api/v1/softphone/auth/logout')->assertNoContent();

    expect(ApiToken::query()->count())->toBe(0)
        ->and(SoftphoneEvent::query()->sole()->event)->toBe(SoftphoneEvents::LOGOUT);

    app('auth')->forgetGuards();
    $this->withToken($client['token'])
        ->getJson('/api/v1/softphone/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('keeps softphone tokens and tenant API tokens apart', function () {
    $api = apiClient(TenantRole::Owner, ['read', 'write']);

    $this->withToken($api['token'])
        ->getJson('/api/v1/softphone/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    $softphone = softphoneClient(TenantRole::Owner);

    $this->withToken($softphone['token'])->getJson('/api/v1/tenant')->assertForbidden();
    $this->withToken($softphone['token'])->getJson('/api/v1/extensions')->assertForbidden();
});

it('stops a token when its tenant is suspended or its user leaves', function () {
    $client = softphoneClient();
    $client['tenant']->update(['status' => TenantStatus::Suspended]);

    $this->withToken($client['token'])
        ->getJson('/api/v1/softphone/me')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'tenant_suspended');

    $other = softphoneClient();
    $other['user']->tenants()->detach($other['tenant']->id);

    $this->withToken($other['token'])
        ->getJson('/api/v1/softphone/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('answers unknown softphone routes with the envelope too', function () {
    $this->getJson('/api/v1/softphone/nothing-here')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found')
        ->assertJsonStructure(['correlation_id']);
});
