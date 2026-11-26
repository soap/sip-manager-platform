<?php

namespace App\Modules\Softphone\Exceptions;

use RuntimeException;

/**
 * An error of the softphone API with a machine-readable code from the contract (softphone plan
 * §4.3). SoftphoneErrorRenderer turns it into the error envelope; extra fields go next to it.
 */
class SoftphoneError extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function invalidCredentials(): self
    {
        return new self(401, 'invalid_credentials', 'The email or password is incorrect.');
    }

    public static function unauthenticated(): self
    {
        return new self(401, 'unauthenticated', 'Sign in again.');
    }

    /**
     * @param  list<array{slug: string, name: string}>  $tenants
     */
    public static function tenantRequired(array $tenants): self
    {
        return new self(409, 'tenant_required', 'Choose the organization to sign in to.', ['tenants' => $tenants]);
    }

    public static function twoFactorRequired(): self
    {
        return new self(409, 'two_factor_required', 'Enter the code from your authenticator app.');
    }

    public static function noTenantMembership(): self
    {
        return new self(403, 'no_tenant_membership', 'This account does not belong to any organization yet.');
    }

    public static function emailNotVerified(): self
    {
        return new self(403, 'email_not_verified', 'Verify your email address on the web first.');
    }

    public static function tenantSuspended(): self
    {
        return new self(403, 'tenant_suspended', 'This organization is suspended.');
    }

    public static function deviceRevoked(): self
    {
        return new self(403, 'device_revoked', 'This device has been signed out.');
    }

    public static function notFound(): self
    {
        return new self(404, 'not_found', 'Not found.');
    }
}
