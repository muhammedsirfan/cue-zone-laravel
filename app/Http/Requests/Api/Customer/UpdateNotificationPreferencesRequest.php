<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Changes the switches of one or more (channel, category) pairs; the others keep
 * theirs.
 */
final class UpdateNotificationPreferencesRequest extends BaseFormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array', 'min:1', 'max:20'],
            'preferences.*.channel' => ['required', Rule::enum(CampaignChannelEnum::class)],
            'preferences.*.category' => ['required', Rule::enum(NotificationCategoryEnum::class)],
            'preferences.*.enabled' => ['required', 'boolean'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->changes() as $index => $change) {
                if (! $change['category']->supportsChannel($change['channel'])) {
                    $validator->errors()->add("preferences.{$index}.channel", __('This category is not sent on that channel.'));
                }

                if (! $change['category']->isOptOutable() && ! $change['enabled']) {
                    $validator->errors()->add("preferences.{$index}.enabled", __('This category cannot be turned off.'));
                }
            }
        }];
    }

    /**
     * @return array<int, array{channel: CampaignChannelEnum, category: NotificationCategoryEnum, enabled: bool}>
     */
    public function changes(): array
    {
        return array_map(static fn (array $change): array => [
            'channel' => CampaignChannelEnum::from($change['channel']),
            'category' => NotificationCategoryEnum::from($change['category']),
            'enabled' => filter_var($change['enabled'], FILTER_VALIDATE_BOOLEAN),
        ], array_values((array) $this->input('preferences')));
    }
}
