<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DevicePlatformEnum;
use App\Http\Requests\BaseFormRequest;
use App\Rules\FcmDeviceToken;
use Illuminate\Validation\Rule;

/**
 * Validates a device registering (or refreshing) its FCM token.
 */
final class RegisterDeviceRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        // Ownership, not capability: the controller writes only against the user.
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'device_id' => ['required', 'string', 'max:64'],
            /**
             * An FCM registration token (64 to 4096 characters) or a Firebase Installation ID
             * (exactly 22 characters of `A-Z a-z 0-9 _ -`).
             */
            // FCM tokens have no documented maximum; 4096 bounds the payload.
            'token' => ['required', 'string', 'min:22', 'max:'.FcmDeviceToken::MAX_LENGTH, new FcmDeviceToken],
            'platform' => ['required', Rule::enum(DevicePlatformEnum::class)],
            'app_version' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'device_model' => ['nullable', 'string', 'max:120'],
            'os_version' => ['nullable', 'string', 'max:32'],
            'browser' => ['nullable', 'string', 'max:64'],
            'locale' => ['nullable', 'string', 'max:16'],
            'timezone' => ['nullable', 'string', 'max:64'],
            // No `topics`: subscriptions are derived from the owner's
            // preferences server-side. Accepting them here would let a device
            // subscribe itself to a category its owner had opted out of.
        ];
    }
}
