<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Nodes\Models\TenantPbxAssignment;
use App\Modules\Softphone\Enums\DeviceStatus;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Softphone\Models\UserExtension;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\ApiToken;
use App\Modules\Tenancy\Models\TenantMembership;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * An admin signed in to the web, a tenant on a node with extension 203, and a member of it.
 *
 * @return array{admin: User, member: User, assignment: TenantPbxAssignment, extension: Extension}
 */
function softphoneAdminSetup(TenantRole $role = TenantRole::Admin): array
{
    $assignment = TenantPbxAssignment::factory()->create();
    $admin = signIn();
    $member = User::factory()->create(['name' => 'Somchai']);

    foreach ([[$admin, $role], [$member, TenantRole::Member]] as [$user, $userRole]) {
        TenantMembership::withoutTenantScope()->create(['tenant_id' => $assignment->tenant_id, 'user_id' => $user->id, 'role' => $userRole]);
    }

    $extension = Extension::factory()->on($assignment)->create(['extension_number' => '203']);

    return ['admin' => $admin, 'member' => $member, 'assignment' => $assignment, 'extension' => $extension];
}

it('gives an extension to a member and shows it on the Extensions page', function () {
    $setup = softphoneAdminSetup();
    $tenant = $setup['assignment']->tenant;

    $this->patch(route('tenant.extensions.user', [$tenant, $setup['extension']->id]), ['user_id' => $setup['member']->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(UserExtension::withoutTenantScope()->sole()->only('tenant_id', 'user_id', 'extension_id'))
        ->toBe(['tenant_id' => $tenant->id, 'user_id' => $setup['member']->id, 'extension_id' => $setup['extension']->id])
        ->and(AuditLog::query()->where('action', 'extension.user_assigned')->sole()->summary)
        ->toBe(['extension_number' => '203', 'from' => null, 'to' => $setup['member']->email]);

    $this->get(route('tenant.extensions.index', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('extensions.0.user_id', $setup['member']->id)
            ->where('members', fn ($members) => collect($members)->pluck('name')->contains('Somchai')));
});

it('moves an extension to another member and takes it from the old one\'s devices', function () {
    $setup = softphoneAdminSetup();
    $tenant = $setup['assignment']->tenant;
    UserExtension::factory()->of($setup['member'], $setup['extension'])->create();
    $device = SoftphoneDevice::factory()->of($setup['member'], $tenant)->create(['extension_id' => $setup['extension']->id]);

    $this->patch(route('tenant.extensions.user', [$tenant, $setup['extension']->id]), ['user_id' => $setup['admin']->id])->assertSessionHasNoErrors();

    expect(UserExtension::withoutTenantScope()->sole()->user_id)->toBe($setup['admin']->id)
        ->and($device->fresh()->extension_id)->toBeNull();

    $this->patch(route('tenant.extensions.user', [$tenant, $setup['extension']->id]), ['user_id' => null])->assertSessionHasNoErrors();

    expect(UserExtension::withoutTenantScope()->count())->toBe(0);
});

it('only gives extensions to members, and only owners and admins may', function () {
    $setup = softphoneAdminSetup();
    $tenant = $setup['assignment']->tenant;
    $stranger = User::factory()->create();

    $this->patch(route('tenant.extensions.user', [$tenant, $setup['extension']->id]), ['user_id' => $stranger->id])
        ->assertSessionHasErrors('user_id');

    $plain = softphoneAdminSetup(TenantRole::Member);

    $this->patch(route('tenant.extensions.user', [$plain['assignment']->tenant, $plain['extension']->id]), ['user_id' => $plain['member']->id])
        ->assertForbidden();

    expect(UserExtension::withoutTenantScope()->count())->toBe(0);
});

it('lists the tenant\'s devices and lets an admin sign one out', function () {
    $setup = softphoneAdminSetup();
    $tenant = $setup['assignment']->tenant;
    $client = softphoneClient(assignment: $setup['assignment'], user: $setup['member']);
    $device = SoftphoneDevice::factory()->of($setup['member'], $tenant)->create(['personal_access_token_id' => $client['token_id'], 'extension_id' => $setup['extension']->id]);
    SoftphoneDevice::factory()->of($setup['member'], TenantPbxAssignment::factory()->code('1021')->create()->tenant)->create();

    $this->actingAs($setup['admin'])
        ->get(route('tenant.softphone-devices.index', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->component('tenants/softphone-devices/Index')
            ->has('devices', 1)
            ->where('devices.0.id', $device->id)
            ->where('devices.0.user.name', 'Somchai')
            ->where('devices.0.extension.extension_number', '203'));

    $this->delete(route('tenant.softphone-devices.destroy', [$tenant, $device->id]))->assertRedirect();

    expect($device->fresh()->status)->toBe(DeviceStatus::Revoked)
        ->and(ApiToken::query()->whereKey($client['token_id'])->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'softphone_device.revoked')->sole()->subject_id)->toBe($device->id);
});

it('keeps the devices page to owners and admins', function () {
    $setup = softphoneAdminSetup(TenantRole::Member);

    $this->get(route('tenant.softphone-devices.index', $setup['assignment']->tenant))->assertForbidden();
});

it('revokes the devices and frees the extensions of a member who is removed', function () {
    $setup = softphoneAdminSetup(TenantRole::Owner);
    $tenant = $setup['assignment']->tenant;
    $client = softphoneClient(assignment: $setup['assignment'], user: $setup['member']);
    UserExtension::factory()->of($setup['member'], $setup['extension'])->create();
    $device = SoftphoneDevice::factory()->of($setup['member'], $tenant)->create(['personal_access_token_id' => $client['token_id']]);
    $membership = TenantMembership::withoutTenantScope()->where('tenant_id', $tenant->id)->where('user_id', $setup['member']->id)->sole();

    $this->actingAs($setup['admin'])->delete(route('tenant.members.destroy', [$tenant, $membership->id]))->assertSessionHasNoErrors();

    expect($device->fresh()->status)->toBe(DeviceStatus::Revoked)
        ->and(UserExtension::withoutTenantScope()->count())->toBe(0)
        ->and(ApiToken::query()->count())->toBe(0);
});

it('leaves softphone tokens off the API tokens page', function () {
    $setup = softphoneAdminSetup();
    $tenant = $setup['assignment']->tenant;
    softphoneClient(assignment: $setup['assignment'], user: $setup['member']);
    $setup['admin']->createToken('CRM', ['read'])->accessToken->forceFill(['tenant_id' => $tenant->id])->save();

    $this->actingAs($setup['admin'])
        ->get(route('tenant.api-tokens.index', $tenant))
        ->assertInertia(fn (Assert $page) => $page->has('tokens', 1)->where('tokens.0.name', 'CRM'));
});
