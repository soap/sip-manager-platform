<?php

use App\Models\User;
use App\Modules\Nodes\Models\TenantPbxAssignment;
use App\Modules\Softphone\Actions\SignInSoftphone;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;

/*
| Helpers for tests of the softphone API. Loaded by tests/Pest.php.
*/

/**
 * A member of a tenant on a node, signed in to the softphone app (a token as auth/login issues).
 *
 * @return array{token: string, token_id: int, user: User, assignment: TenantPbxAssignment, tenant: Tenant}
 */
function softphoneClient(TenantRole $role = TenantRole::Member, ?TenantPbxAssignment $assignment = null, ?User $user = null): array
{
    $assignment ??= TenantPbxAssignment::factory()->create();
    $user ??= User::factory()->create();

    if (! TenantMembership::withoutTenantScope()->where('tenant_id', $assignment->tenant_id)->where('user_id', $user->id)->exists()) {
        TenantMembership::withoutTenantScope()->create(['tenant_id' => $assignment->tenant_id, 'user_id' => $user->id, 'role' => $role]);
    }

    $issued = $user->createToken('Pixel 9', [SignInSoftphone::ABILITY]);
    $issued->accessToken->forceFill(['tenant_id' => $assignment->tenant_id])->save();

    // a new token in the same test must not reuse the user of the last request
    app('auth')->forgetGuards();

    return ['token' => $issued->plainTextToken, 'token_id' => $issued->accessToken->id, 'user' => $user, 'assignment' => $assignment, 'tenant' => $assignment->tenant];
}

/**
 * The body of a device registration.
 *
 * @return array<string, mixed>
 */
function softphoneDevice(string $installationId = '5b0e8c1e-0000-4000-8000-000000000001'): array
{
    return [
        'installation_id' => $installationId,
        'device_name' => 'Samsung SM-S731B',
        'platform' => 'android',
        'app_version' => '0.1.0',
        'os_version' => 'Android 16',
        'capabilities' => ['push' => false, 'srtp' => true, 'tls' => true],
    ];
}
