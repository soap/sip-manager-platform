<?php

namespace App\Modules\Softphone\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Softphone\Actions\ManageSoftphoneDevices;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's softphone devices, for owners and admins, who may sign any of them out.
 */
class SoftphoneDeviceController extends Controller
{
    public function index(Tenant $tenant, ManageSoftphoneDevices $devices): Response
    {
        Gate::authorize('manageExtensions', $tenant);

        return Inertia::render('tenants/softphone-devices/Index', [
            'devices' => $devices->list()->map(fn (SoftphoneDevice $device): array => [
                'id' => $device->id,
                'device_name' => $device->device_name,
                'platform' => $device->platform,
                'app_version' => $device->app_version,
                'os_version' => $device->os_version,
                'status' => $device->status->value,
                'user' => $device->user === null ? null : $device->user->only('name', 'email'),
                'extension' => $device->extension === null ? null : $device->extension->only('extension_number', 'display_name'),
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'revoked_at' => $device->revoked_at?->toIso8601String(),
            ]),
        ]);
    }

    public function destroy(Tenant $tenant, string $device, ManageSoftphoneDevices $devices): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);

        $model = SoftphoneDevice::query()->findOrFail($device);
        $devices->revoke($model, byAdmin: true);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$model->device_name} is signed out."]);

        return back();
    }
}
