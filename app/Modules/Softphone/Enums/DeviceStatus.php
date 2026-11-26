<?php

namespace App\Modules\Softphone\Enums;

/**
 * Whether a softphone device may still fetch its SIP account. A revoked device signs in again to
 * become active; revoking also deletes the token it signed in with.
 */
enum DeviceStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Revoked => 'Revoked',
        };
    }
}
