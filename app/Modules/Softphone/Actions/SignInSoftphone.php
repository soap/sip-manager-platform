<?php

namespace App\Modules\Softphone\Actions;

use App\Models\User;
use App\Modules\Softphone\Exceptions\SoftphoneError;
use App\Modules\Softphone\SoftphoneEvents;
use App\Modules\Tenancy\Models\ApiToken;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Signs a member in from the softphone app and issues a token that works in one tenant and only
 * for the softphone API. The tenant is asked for when the person belongs to several; the code of
 * two-factor authentication (or a recovery code) when they turned it on.
 */
class SignInSoftphone
{
    /** The one ability of a softphone token; tokens of the tenant API never have it. */
    public const ABILITY = 'softphone';

    public function __construct(private SoftphoneEvents $events, private TwoFactorAuthenticationProvider $twoFactor) {}

    /**
     * @return array{token: string, user: User, tenant: Tenant}
     */
    public function handle(string $email, string $password, ?string $tenantSlug, ?string $code, string $deviceName): array
    {
        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            $this->events->record(SoftphoneEvents::LOGIN_FAILED, user: $user, context: ['email' => $email, 'reason' => 'invalid_credentials']);

            throw SoftphoneError::invalidCredentials();
        }

        if (! $user->hasVerifiedEmail()) {
            throw SoftphoneError::emailNotVerified();
        }

        $tenant = $this->tenantOf($user, $tenantSlug);

        if (! $tenant->isActive()) {
            throw SoftphoneError::tenantSuspended();
        }

        if ($user->hasConfirmedTwoFactor()) {
            $this->ensureValidTwoFactorCode($user, $tenant, $code);
        }

        $plainText = DB::transaction(function () use ($user, $tenant, $deviceName): string {
            $new = $user->createToken($deviceName, [self::ABILITY]);

            /** @var ApiToken $token */
            $token = $new->accessToken;
            $token->forceFill(['tenant_id' => $tenant->id])->save();

            $this->events->record(SoftphoneEvents::LOGIN, $tenant, $user, context: ['device_name' => $deviceName]);

            return $new->plainTextToken;
        });

        return ['token' => $plainText, 'user' => $user, 'tenant' => $tenant];
    }

    private function tenantOf(User $user, ?string $slug): Tenant
    {
        /** @var list<Tenant> $tenants */
        $tenants = $user->tenants()->orderBy('name')->get()->all();

        if ($tenants === []) {
            throw SoftphoneError::noTenantMembership();
        }

        $chosen = match (true) {
            filled($slug) => array_find($tenants, fn (Tenant $tenant): bool => $tenant->slug === $slug),
            count($tenants) === 1 => $tenants[0],
            default => null,
        };

        if ($chosen === null) {
            throw SoftphoneError::tenantRequired(array_map(fn (Tenant $tenant): array => ['slug' => $tenant->slug, 'name' => $tenant->name], $tenants));
        }

        return $chosen;
    }

    /**
     * A code from the authenticator app, or one of the recovery codes, which is then used up.
     */
    private function ensureValidTwoFactorCode(User $user, Tenant $tenant, ?string $code): void
    {
        if (blank($code)) {
            throw SoftphoneError::twoFactorRequired();
        }

        $code = trim((string) $code);

        if ($this->twoFactor->verify(Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret), $code)) {
            return;
        }

        $recoveryCode = collect($user->recoveryCodes())->first(fn (string $candidate): bool => hash_equals($candidate, $code));

        if ($recoveryCode !== null) {
            $user->replaceRecoveryCode($recoveryCode);

            return;
        }

        $this->events->record(SoftphoneEvents::LOGIN_FAILED, $tenant, $user, context: ['reason' => 'invalid_two_factor_code']);

        throw ValidationException::withMessages(['code' => 'The code is not valid.']);
    }
}
