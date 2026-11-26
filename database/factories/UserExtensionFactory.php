<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Softphone\Models\UserExtension;
use App\Modules\Telephony\Models\Extension;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Use of() for the user and extension; the tenant is the extension's.
 *
 * @extends Factory<UserExtension>
 */
class UserExtensionFactory extends Factory
{
    protected $model = UserExtension::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [];
    }

    public function of(User $user, Extension $extension): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $extension->tenant_id,
            'user_id' => $user->id,
            'extension_id' => $extension->id,
        ]);
    }
}
