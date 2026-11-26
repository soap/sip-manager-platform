<?php

namespace App\Modules\Softphone;

use App\Models\User;
use App\Modules\Softphone\Http\Middleware\AssignCorrelationId;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Softphone\Models\SoftphoneEvent;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;

/**
 * Records what softphones do. Only allowlisted context keys are kept and every value must be a
 * scalar, so a password, token or SIP secret can never reach the table, even by mistake.
 */
class SoftphoneEvents
{
    public const LOGIN = 'login';

    public const LOGIN_FAILED = 'login_failed';

    public const LOGOUT = 'logout';

    public const DEVICE_REGISTERED = 'device_registered';

    public const DEVICE_REVOKED = 'device_revoked';

    /** Context keys that may be stored; anything else is dropped. */
    private const ALLOWED_KEYS = ['reason', 'email', 'device_name', 'platform', 'app_version', 'os_version', 'reactivated', 'by', 'extension_number'];

    public function __construct(private Request $request) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $event, ?Tenant $tenant = null, ?User $user = null, ?SoftphoneDevice $device = null, array $context = []): SoftphoneEvent
    {
        return SoftphoneEvent::query()->create([
            'tenant_id' => $tenant?->getKey() ?? $device?->tenant_id,
            'user_id' => $user?->getKey() ?? $device?->user_id,
            'softphone_device_id' => $device?->getKey(),
            'event' => $event,
            'context' => self::allowlist($context) ?: null,
            'ip_address' => $this->request->ip(),
            'correlation_id' => Context::get(AssignCorrelationId::CONTEXT_KEY),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, scalar|null>
     */
    public static function allowlist(array $context): array
    {
        return array_filter(
            array_intersect_key($context, array_flip(self::ALLOWED_KEYS)),
            fn (mixed $value): bool => $value === null || is_scalar($value),
        );
    }
}
