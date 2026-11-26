<?php

use App\Modules\Nodes\Models\TenantPbxAssignment;
use App\Modules\Softphone\Enums\DeviceStatus;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Softphone\Models\SoftphoneEvent;
use App\Modules\Softphone\Models\UserExtension;
use App\Modules\Softphone\SoftphoneEvents;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Models\ApiToken;

it('registers a device once per installation and gives it the user\'s first extension', function () {
    $client = softphoneClient();
    $first = Extension::factory()->on($client['assignment'])->create(['extension_number' => '203']);
    $second = Extension::factory()->on($client['assignment'])->create(['extension_number' => '202']);
    UserExtension::factory()->of($client['user'], $first)->create();
    UserExtension::factory()->of($client['user'], $second)->create();

    $response = $this->withToken($client['token'])
        ->postJson('/api/v1/softphone/devices/register', softphoneDevice())
        ->assertCreated()
        ->assertJsonPath('device.status', 'active');

    $device = SoftphoneDevice::withoutTenantScope()->sole();
    expect($response->json('device.id'))->toBe($device->id)
        ->and($device->tenant_id)->toBe($client['tenant']->id)
        ->and($device->extension_id)->toBe($first->id)
        ->and($device->personal_access_token_id)->toBe($client['token_id'])
        ->and($device->capabilities)->toBe(['push' => false, 'srtp' => true, 'tls' => true]);

    $this->withToken($client['token'])
        ->postJson('/api/v1/softphone/devices/register', softphoneDevice())
        ->assertOk()
        ->assertJsonPath('device.id', $device->id);

    expect(SoftphoneDevice::withoutTenantScope()->count())->toBe(1)
        ->and(SoftphoneEvent::query()->where('event', SoftphoneEvents::DEVICE_REGISTERED)->count())->toBe(1);
});

it('drops the old token when the app signs in again on the same device', function () {
    $client = softphoneClient();
    $this->withToken($client['token'])->postJson('/api/v1/softphone/devices/register', softphoneDevice())->assertCreated();

    $again = softphoneClient(assignment: $client['assignment'], user: $client['user']);
    $this->withToken($again['token'])->postJson('/api/v1/softphone/devices/register', softphoneDevice())->assertOk();

    expect(ApiToken::query()->pluck('id')->all())->toBe([$again['token_id']])
        ->and(SoftphoneDevice::withoutTenantScope()->sole()->personal_access_token_id)->toBe($again['token_id']);
});

it('makes a revoked device active again when its user signs in on it again', function () {
    $client = softphoneClient();
    $device = SoftphoneDevice::factory()->of($client['user'], $client['tenant'])->revoked()->create(['installation_id' => softphoneDevice()['installation_id']]);

    $this->withToken($client['token'])
        ->postJson('/api/v1/softphone/devices/register', softphoneDevice())
        ->assertOk()
        ->assertJsonPath('device.id', $device->id)
        ->assertJsonPath('device.status', 'active');

    expect($device->fresh()->revoked_at)->toBeNull()
        ->and(SoftphoneEvent::query()->sole()->context['reactivated'])->toBeTrue();
});

it('lets the user revoke their own device, which signs the app out', function () {
    $client = softphoneClient();
    $id = $this->withToken($client['token'])->postJson('/api/v1/softphone/devices/register', softphoneDevice())->json('device.id');

    $this->withToken($client['token'])->deleteJson("/api/v1/softphone/devices/{$id}")->assertNoContent();

    $device = SoftphoneDevice::withoutTenantScope()->sole();
    expect($device->status)->toBe(DeviceStatus::Revoked)
        ->and($device->revoked_at)->not->toBeNull()
        ->and(ApiToken::query()->count())->toBe(0)
        ->and(SoftphoneEvent::query()->where('event', SoftphoneEvents::DEVICE_REVOKED)->sole()->context)->toBe(['by' => 'user']);

    app('auth')->forgetGuards();
    $this->withToken($client['token'])->deleteJson("/api/v1/softphone/devices/{$id}")->assertUnauthorized();
});

it('does not reach devices of other users or other tenants', function () {
    $client = softphoneClient();
    $colleague = softphoneClient(assignment: $client['assignment']);
    $colleaguesDevice = SoftphoneDevice::factory()->of($colleague['user'], $colleague['tenant'])->create();

    // the same person in another tenant
    $elsewhere = TenantPbxAssignment::factory()->code('1021')->create(['pbx_node_id' => $client['assignment']->pbx_node_id]);
    softphoneClient(assignment: $elsewhere, user: $client['user']);
    $ownDeviceElsewhere = SoftphoneDevice::factory()->of($client['user'], $elsewhere->tenant)->create();

    foreach ([$colleaguesDevice, $ownDeviceElsewhere] as $device) {
        $this->withToken($client['token'])
            ->deleteJson("/api/v1/softphone/devices/{$device->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        expect($device->fresh()->status)->toBe(DeviceStatus::Active);
    }
});

it('refuses a device with invalid details', function () {
    $client = softphoneClient();

    $this->withToken($client['token'])
        ->postJson('/api/v1/softphone/devices/register', [...softphoneDevice('bad id!'), 'platform' => 'symbian', 'capabilities' => ['push' => 'maybe']])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors(['installation_id', 'platform', 'capabilities.push']);

    expect(SoftphoneDevice::withoutTenantScope()->count())->toBe(0);
});
