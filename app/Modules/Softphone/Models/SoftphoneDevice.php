<?php

namespace App\Modules\Softphone\Models;

use App\Models\User;
use App\Modules\Softphone\Enums\DeviceStatus;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Modules\Tenancy\Models\ApiToken;
use Database\Factories\SoftphoneDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An installation of the softphone app of a user in a tenant, keyed by the app's installation id.
 * For now every device of an extension uses the extension's own SIP account (plan §5 #1 (b)).
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $user_id
 * @property int|null $extension_id
 * @property int|null $personal_access_token_id
 * @property string $installation_id
 * @property string $device_name
 * @property string $platform
 * @property string|null $app_version
 * @property string|null $os_version
 * @property array{push?: bool, srtp?: bool, tls?: bool}|null $capabilities
 * @property DeviceStatus $status
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['tenant_id', 'user_id', 'extension_id', 'personal_access_token_id', 'installation_id', 'device_name', 'platform', 'app_version', 'os_version', 'capabilities', 'status', 'last_seen_at', 'revoked_at'])]
#[UseFactory(SoftphoneDeviceFactory::class)]
class SoftphoneDevice extends Model
{
    /** @use HasFactory<SoftphoneDeviceFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    /** The morph name in the audit log (registered in AppServiceProvider). */
    public const MORPH = 'softphone_device';

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'status' => DeviceStatus::class,
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isRevoked(): bool
    {
        return $this->status === DeviceStatus::Revoked;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Extension, $this>
     */
    public function extension(): BelongsTo
    {
        return $this->belongsTo(Extension::class)->withoutGlobalScope(Extension::TENANT_SCOPE);
    }

    /**
     * @return BelongsTo<ApiToken, $this>
     */
    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'personal_access_token_id');
    }
}
