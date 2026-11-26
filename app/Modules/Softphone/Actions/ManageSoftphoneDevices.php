<?php

namespace App\Modules\Softphone\Actions;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Softphone\Enums\DeviceStatus;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Softphone\Models\UserExtension;
use App\Modules\Softphone\SoftphoneEvents;
use App\Modules\Tenancy\Models\ApiToken;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Registers and revokes the softphone devices of the tenant in the context. A device is one
 * installation of the app (its installation id) of one user; registering it again is safe and
 * binds it to the token it now signs in with. Revoking deletes that token, so the app is signed
 * out at once; signing in again makes the device active again.
 */
class ManageSoftphoneDevices
{
    public function __construct(private SoftphoneEvents $events, private Audit $audit) {}

    /**
     * @param  array{installation_id: string, device_name: string, platform: string, app_version?: string|null, os_version?: string|null, capabilities?: array<string, bool>|null}  $details
     * @return array{device: SoftphoneDevice, created: bool}
     */
    public function register(User $user, ApiToken $token, array $details): array
    {
        return DB::transaction(function () use ($user, $token, $details): array {
            $device = SoftphoneDevice::query()
                ->where('user_id', $user->id)
                ->where('installation_id', $details['installation_id'])
                ->lockForUpdate()
                ->first();

            $created = $device === null;
            $reactivated = $device?->isRevoked() ?? false;
            $previousTokenId = $device?->personal_access_token_id;

            $device ??= new SoftphoneDevice(['user_id' => $user->id, 'installation_id' => $details['installation_id']]);
            $device->fill([
                'extension_id' => $this->firstExtensionIdOf($user),
                'personal_access_token_id' => $token->id,
                'device_name' => $details['device_name'],
                'platform' => $details['platform'],
                'app_version' => $details['app_version'] ?? null,
                'os_version' => $details['os_version'] ?? null,
                'capabilities' => $details['capabilities'] ?? null,
                'status' => DeviceStatus::Active,
                'revoked_at' => null,
                'last_seen_at' => now(),
            ])->save();

            // the app signed in again on this device: its old token is of no further use
            if ($previousTokenId !== null && $previousTokenId !== $token->id) {
                ApiToken::query()->whereKey($previousTokenId)->delete();
            }

            if ($created || $reactivated || $device->wasChanged(['device_name', 'app_version', 'os_version'])) {
                $this->events->record(SoftphoneEvents::DEVICE_REGISTERED, user: $user, device: $device, context: [
                    'device_name' => $device->device_name,
                    'platform' => $device->platform,
                    'app_version' => $device->app_version,
                    'os_version' => $device->os_version,
                    'reactivated' => $reactivated,
                ]);
            }

            return ['device' => $device, 'created' => $created];
        });
    }

    /**
     * Revokes a device, by its own user from the app or by an owner or admin from the web.
     */
    public function revoke(SoftphoneDevice $device, bool $byAdmin = false): void
    {
        if ($device->isRevoked()) {
            return;
        }

        DB::transaction(function () use ($device, $byAdmin): void {
            if ($device->personal_access_token_id !== null) {
                ApiToken::query()->whereKey($device->personal_access_token_id)->delete();
            }

            $device->update(['status' => DeviceStatus::Revoked, 'revoked_at' => now(), 'personal_access_token_id' => null]);

            $this->events->record(SoftphoneEvents::DEVICE_REVOKED, device: $device, context: ['by' => $byAdmin ? 'admin' : 'user']);

            if ($byAdmin) {
                $this->audit->record('softphone_device.revoked', $device, ['device_name' => $device->device_name, 'user' => $device->user?->email]);
            }
        });
    }

    /**
     * When a member leaves the tenant: their devices are revoked and their extensions freed. Their
     * tokens of the tenant are deleted with the membership (ManageApiTokens::revokeAllOf).
     */
    public function forgetUser(User $user): void
    {
        $now = now();

        SoftphoneDevice::query()
            ->where('user_id', $user->id)
            ->where('status', DeviceStatus::Active)
            ->update(['status' => DeviceStatus::Revoked, 'revoked_at' => $now, 'personal_access_token_id' => null, 'updated_at' => $now]);

        UserExtension::query()->where('user_id', $user->id)->delete();
    }

    /**
     * The tenant's devices, active first, then the most recently seen.
     *
     * @return Collection<int, SoftphoneDevice>
     */
    public function list(): Collection
    {
        return SoftphoneDevice::query()
            ->with(['user:id,name,email', 'extension:id,extension_number,display_name'])
            ->orderByRaw('case when status = ? then 0 else 1 end', [DeviceStatus::Active->value])
            ->orderByDesc('last_seen_at')
            ->get();
    }

    /**
     * The extension the app uses for now: the first one given to the user (softphone plan §5 #10).
     */
    public function firstExtensionIdOf(User $user): ?int
    {
        return UserExtension::query()->where('user_id', $user->id)->orderBy('id')->value('extension_id');
    }
}
