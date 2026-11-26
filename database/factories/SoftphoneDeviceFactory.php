<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Softphone\Enums\DeviceStatus;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Use of() for the user and tenant; revoked() for a signed-out device.
 *
 * @extends Factory<SoftphoneDevice>
 */
class SoftphoneDeviceFactory extends Factory
{
    protected $model = SoftphoneDevice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'installation_id' => fake()->uuid(),
            'device_name' => fake()->randomElement(['Samsung SM-S731B', 'Pixel 9', 'Xiaomi 14']),
            'platform' => 'android',
            'app_version' => '0.1.0',
            'os_version' => 'Android 16',
            'capabilities' => ['push' => false, 'srtp' => true, 'tls' => true],
            'status' => DeviceStatus::Active,
            'last_seen_at' => now(),
        ];
    }

    public function of(User $user, Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->id, 'user_id' => $user->id]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['status' => DeviceStatus::Revoked, 'revoked_at' => now()]);
    }
}
