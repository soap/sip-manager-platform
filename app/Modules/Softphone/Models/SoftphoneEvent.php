<?php

namespace App\Modules\Softphone\Models;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a softphone did: sign-ins, devices registered and revoked. Rows are only ever added, and
 * the context only holds allowlisted keys (see SoftphoneEvents), never a secret.
 *
 * @property int $id
 * @property string|null $tenant_id
 * @property int|null $user_id
 * @property string|null $softphone_device_id
 * @property string $event
 * @property array<string, scalar|null>|null $context
 * @property string|null $ip_address
 * @property string|null $correlation_id
 * @property Carbon $created_at
 */
#[Fillable(['tenant_id', 'user_id', 'softphone_device_id', 'event', 'context', 'ip_address', 'correlation_id'])]
class SoftphoneEvent extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
