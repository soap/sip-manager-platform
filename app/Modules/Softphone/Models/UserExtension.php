<?php

namespace App\Modules\Softphone\Models;

use App\Models\User;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\UserExtensionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The member of the tenant who uses an extension. The softphone app of that person gets the
 * extension's SIP account; an extension has at most one user.
 *
 * @property int $id
 * @property string $tenant_id
 * @property int $user_id
 * @property int $extension_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['tenant_id', 'user_id', 'extension_id'])]
#[UseFactory(UserExtensionFactory::class)]
class UserExtension extends Model
{
    /** @use HasFactory<UserExtensionFactory> */
    use BelongsToTenant, HasFactory;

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
}
