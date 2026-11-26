<?php

namespace App\Modules\Softphone\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RegisterDeviceRequest extends FormRequest
{
    /** Platforms the app is built for. */
    public const PLATFORMS = ['android'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'device_name' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'string', 'in:'.implode(',', self::PLATFORMS)],
            'app_version' => ['nullable', 'string', 'max:32'],
            'os_version' => ['nullable', 'string', 'max:64'],
            'capabilities' => ['nullable', 'array:push,srtp,tls'],
            'capabilities.push' => ['boolean'],
            'capabilities.srtp' => ['boolean'],
            'capabilities.tls' => ['boolean'],
        ];
    }

    /**
     * @return array{installation_id: string, device_name: string, platform: string, app_version: string|null, os_version: string|null, capabilities: array<string, bool>|null}
     */
    public function details(): array
    {
        /** @var array<string, mixed>|null $capabilities */
        $capabilities = $this->validated('capabilities');

        return [
            'installation_id' => $this->string('installation_id')->toString(),
            'device_name' => $this->string('device_name')->toString(),
            'platform' => $this->string('platform')->toString(),
            'app_version' => $this->filled('app_version') ? $this->string('app_version')->toString() : null,
            'os_version' => $this->filled('os_version') ? $this->string('os_version')->toString() : null,
            'capabilities' => $capabilities === null ? null : array_map(fn (mixed $value): bool => (bool) $value, $capabilities),
        ];
    }
}
