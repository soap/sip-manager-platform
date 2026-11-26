<?php

namespace App\Modules\Softphone\Http\Middleware;

use App\Models\User;
use App\Modules\Softphone\Actions\SignInSoftphone;
use App\Modules\Softphone\Exceptions\SoftphoneError;
use App\Modules\Tenancy\Models\ApiToken;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The softphone's counterpart of SetApiTenant: only a token from the softphone sign-in (ability
 * "softphone" and nothing else) gets in, and its tenant becomes the current one. Tokens of the
 * tenant API cannot reach the softphone API, and softphone tokens cannot reach the tenant API,
 * which needs "read" or "write".
 */
class SetSoftphoneTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user === null || ! $token instanceof ApiToken || $token->tenant_id === null || $token->abilities !== [SignInSoftphone::ABILITY]) {
            throw SoftphoneError::unauthenticated();
        }

        $tenant = $token->tenant;

        // a member who left (their tokens are deleted then, so this is a safety net)
        if ($tenant === null || $user->roleIn($tenant) === null) {
            throw SoftphoneError::unauthenticated();
        }

        if (! $tenant->isActive()) {
            throw SoftphoneError::tenantSuspended();
        }

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->set(null);
        }
    }
}
