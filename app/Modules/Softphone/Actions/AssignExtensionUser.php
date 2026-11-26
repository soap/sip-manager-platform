<?php

namespace App\Modules\Softphone\Actions;

use App\Modules\Audit\Audit;
use App\Modules\Softphone\Models\SoftphoneDevice;
use App\Modules\Softphone\Models\UserExtension;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Models\TenantMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives an extension of the tenant in the context to one of its members, whose softphone then
 * gets its SIP account, or takes it away (null). The previous user's devices lose the extension;
 * since all devices share the extension's SIP password for now, rotate it to lock a device out.
 */
class AssignExtensionUser
{
    public function __construct(private Audit $audit) {}

    public function handle(Extension $extension, ?int $userId): void
    {
        $membership = null;

        if ($userId !== null) {
            $membership = TenantMembership::query()->with('user:id,email')->where('user_id', $userId)->first();

            if ($membership === null) {
                throw ValidationException::withMessages(['user_id' => 'Choose a member of this tenant.']);
            }
        }

        $current = UserExtension::query()->with('user:id,email')->where('extension_id', $extension->id)->first();

        if ($current?->user_id === $userId) {
            return;
        }

        DB::transaction(function () use ($extension, $current, $membership): void {
            if ($current !== null) {
                $current->delete();

                SoftphoneDevice::query()
                    ->where('user_id', $current->user_id)
                    ->where('extension_id', $extension->id)
                    ->update(['extension_id' => null]);
            }

            if ($membership !== null) {
                UserExtension::query()->create(['user_id' => $membership->user_id, 'extension_id' => $extension->id]);
            }

            $this->audit->record('extension.user_assigned', $extension, [
                'extension_number' => $extension->extension_number,
                'from' => $current?->user?->email,
                'to' => $membership?->user->email,
            ]);
        });
    }
}
