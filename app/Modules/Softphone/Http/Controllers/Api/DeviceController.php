<?php

namespace App\Modules\Softphone\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Softphone\Actions\ManageSoftphoneDevices;
use App\Modules\Softphone\Exceptions\SoftphoneError;
use App\Modules\Softphone\Http\Requests\RegisterDeviceRequest;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Tenancy\Models\ApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The signed-in user's own devices (softphone plan §4.3). Another user's device, or one of another
 * tenant, is "not found".
 */
class DeviceController extends Controller
{
    /**
     * Idempotent per installation id: 201 the first time, 200 after.
     */
    public function register(RegisterDeviceRequest $request, ManageSoftphoneDevices $devices): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var ApiToken $token */
        $token = $user->currentAccessToken();

        $result = $devices->register($user, $token, $request->details());

        return response()->json(
            ['device' => ['id' => $result['device']->id, 'status' => $result['device']->status->value]],
            $result['created'] ? 201 : 200,
        );
    }

    public function destroy(Request $request, string $device, ManageSoftphoneDevices $devices): Response
    {
        $model = SoftphoneDevice::query()->whereKey($device)->where('user_id', $request->user()?->getKey())->first()
            ?? throw SoftphoneError::notFound();

        $devices->revoke($model);

        return response()->noContent();
    }
}
