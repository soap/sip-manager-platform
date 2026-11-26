<?php

namespace App\Modules\Softphone\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Softphone\Actions\SignInSoftphone;
use App\Modules\Softphone\Http\Requests\SoftphoneLoginRequest;
use App\Modules\Softphone\SoftphoneEvents;
use App\Modules\Tenancy\Models\ApiToken;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Sign-in of the softphone app (softphone plan §4.3). IDs are strings in every answer.
 */
class AuthController extends Controller
{
    public function login(SoftphoneLoginRequest $request, SignInSoftphone $signIn): JsonResponse
    {
        $result = $signIn->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->filled('tenant') ? $request->string('tenant')->toString() : null,
            $request->filled('code') ? $request->string('code')->toString() : null,
            $request->string('device_name')->toString(),
        );

        return response()->json([
            'token' => $result['token'],
            'user' => self::user($result['user']),
            'tenant' => self::tenant($result['tenant']),
        ]);
    }

    /**
     * Deletes the token of this request; the device stays registered.
     */
    public function logout(Request $request, SoftphoneEvents $events, TenantContext $context): Response
    {
        /** @var User $user */
        $user = $request->user();

        /** @var ApiToken $token */
        $token = $user->currentAccessToken();
        $token->delete();

        $events->record(SoftphoneEvents::LOGOUT, $context->tenant(), $user);

        return response()->noContent();
    }

    public function me(Request $request, TenantContext $context): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Tenant $tenant */
        $tenant = $context->tenant();

        return response()->json([
            'user' => self::user($user),
            'tenant' => self::tenant($tenant),
            'role' => $user->roleIn($tenant)?->value,
        ]);
    }

    /**
     * @return array{id: string, name: string, email: string}
     */
    private static function user(User $user): array
    {
        return ['id' => (string) $user->id, 'name' => $user->name, 'email' => $user->email];
    }

    /**
     * @return array{id: string, slug: string, name: string}
     */
    private static function tenant(Tenant $tenant): array
    {
        return ['id' => $tenant->id, 'slug' => $tenant->slug, 'name' => $tenant->name];
    }
}
