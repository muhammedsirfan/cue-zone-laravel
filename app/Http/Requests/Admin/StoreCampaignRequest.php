<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\DevicePlatformEnum;
use App\Enums\FoundationEntity;
use App\Enums\NotificationCategoryEnum;
use App\Enums\StatusEnum;
use App\Http\Requests\BaseFormRequest;
use App\Models\NotificationCampaign;
use App\Rules\CampaignLink;
use App\Rules\OwnedUpload;
use App\Support\Fcm\PushMessage;
use App\Support\Notifications\CampaignSmsEstimator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a composed campaign. Precognition surfaces these rules on the
 * compose page, so there is no duplicate client-side schema.
 */
final class StoreCampaignRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(FoundationEntity::Notifications->key(ActionEnum::Create)) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],

            'channels' => ['required', 'array', 'min:1', function (string $attribute, mixed $value, Closure $fail): void {
                $audience = CampaignAudienceEnum::tryFrom((string) $this->input('audience'));
                $category = NotificationCategoryEnum::tryFrom((string) $this->input('category'));

                foreach (CampaignChannelEnum::fromValues(array_filter((array) $value, is_string(...))) as $channel) {
                    if ($audience !== null && ! $audience->offersChannel($channel)) {
                        $fail(match ($audience->channelRefusal($channel)) {
                            'sms_customers_only' => 'SMS can only be sent to customers.',
                            'customer_topic_push_only' => "{$channel->label()} cannot be sent to a customer topic, because a topic is delivered by push only.",
                            default => "{$channel->label()} cannot be sent to a topic, because a topic has no list of people to write entries for.",
                        });
                    }

                    if ($category !== null && ! $category->supportsChannel($channel)) {
                        $fail("{$category->label()} notifications cannot be sent by {$channel->label()}.");
                    }
                }
            }],
            'channels.*' => [Rule::enum(CampaignChannelEnum::class)],

            'category' => [
                'required',
                Rule::enum(NotificationCategoryEnum::class),
                // A topic send reaches a subscriber list. Security is the one
                // category a user may not leave, and Service is delivered per
                // person — neither may become a list.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $isTopic = CampaignAudienceEnum::tryFrom((string) $this->input('audience'))?->isTopic() ?? false;
                    $category = NotificationCategoryEnum::tryFrom((string) $value);

                    if ($isTopic && $category !== null && ! $category->isTopicable()) {
                        $fail("{$category->label()} notifications cannot be sent to a topic.");
                    }

                    $audience = CampaignAudienceEnum::tryFrom((string) $this->input('audience'));

                    if ($audience !== null && $category !== null && ! $audience->offersCategory($category)) {
                        $fail("{$category->label()} notifications skip consent, so they can only go to specific customers, not to every customer.");
                    }
                },
            ],

            // Only the selected channels' content is validated; prepareForValidation
            // has already dropped the rest.
            'content' => ['nullable', 'array'],
            // Every per-channel field is OPTIONAL: absent means the channel
            // inherits the shared message above, which is what lets the composer
            // keep each channel's section closed until it needs to differ.
            'content.fcm.title' => ['nullable', 'string', 'max:120'],
            'content.fcm.body' => ['nullable', 'string', 'max:1000'],
            'content.fcm.image' => ['nullable', 'string', 'max:2048'],
            'content.fcm.action_url' => ['nullable', 'string', 'max:2048', $this->customerLinkRule()],
            'content.fcm.sound' => ['nullable', 'boolean'],
            'content.fcm.data' => ['nullable', 'array'],
            'content.fcm.data.*.key' => ['required_with:content.fcm.data', 'string', 'max:64', function (string $attribute, mixed $value, Closure $fail): void {
                // A built-in key in the custom data would be sent beside, or in place of, the real one.
                if (is_string($value) && in_array(mb_strtolower(mb_trim($value)), PushMessage::RESERVED_DATA_KEYS, true)) {
                    $fail('The :attribute is reserved: title, body, image, link, tag and sound are set by the campaign itself.');
                }
            }],
            'content.fcm.data.*.value' => ['nullable', 'string', 'max:512'],

            'content.mail.subject' => ['nullable', 'string', 'max:200'],
            'content.mail.title' => ['nullable', 'string', 'max:120'],
            'content.mail.html' => ['nullable', 'string', 'max:50000'],
            'content.mail.attachments' => ['nullable', 'array', 'max:5'],
            // A fresh token, or a stored reference this sender owns. Accepting an
            // arbitrary reference let them attach any file the app had ever
            // stored; accepting only a token would break an unchanged edit.
            'content.mail.attachments.*' => ['string', new OwnedUpload()],

            'content.database.title' => ['nullable', 'string', 'max:120'],
            'content.database.body' => ['nullable', 'string', 'max:1000'],
            'content.database.link' => ['nullable', 'string', 'max:2048', $this->customerLinkRule()],

            'content.sms.body' => ['nullable', 'string', 'max:640'],

            'audience' => ['required', Rule::enum(CampaignAudienceEnum::class)],

            // No `topic` field: it is derived from the category, so an operator
            // cannot broadcast to a topic nobody can unsubscribe from.

            'filters.user_uuids' => [
                Rule::requiredIf(fn (): bool => $this->input('audience') === CampaignAudienceEnum::Users->value),
                'array',
            ],
            'filters.user_uuids.*' => ['string', 'exists:users,uuid'],

            'filters.customer_uuids' => [
                Rule::requiredIf(fn (): bool => $this->input('audience') === CampaignAudienceEnum::CustomerList->value),
                'array',
            ],
            'filters.customer_uuids.*' => ['string', 'exists:customers,uuid'],
            'filters.locales' => ['nullable', 'array'],
            'filters.locales.*' => ['string', Rule::in((array) config('app.locales'))],

            'filters.roles' => ['nullable', 'array'],
            'filters.roles.*' => ['string', 'exists:roles,name'],
            'filters.user_status' => ['nullable', 'array'],
            'filters.user_status.*' => [Rule::in(array_column(StatusEnum::cases(), 'value'))],
            'filters.search' => ['nullable', 'string', 'max:255'],
            'filters.registered_from' => ['nullable', 'date'],
            'filters.registered_to' => ['nullable', 'date', 'after_or_equal:filters.registered_from'],
            'filters.platforms' => ['nullable', 'array'],
            'filters.platforms.*' => [Rule::enum(DevicePlatformEnum::class)],
            'filters.app_versions' => ['nullable', 'array'],
            'filters.app_versions.*' => ['string', 'max:32'],
            'filters.active_since' => ['nullable', 'date'],

            'schedule' => ['required', 'boolean'],
            'scheduled_at' => [
                Rule::requiredIf(fn (): bool => (bool) $this->boolean('schedule')),
                'nullable', 'date', 'after:now',
            ],
        ];
    }

    /**
     * The SMS cap check runs only once every other rule has passed, on the
     * validated values: a bad date or a non-string body would otherwise reach
     * the estimate and 500.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // Live validation checks a subset of fields, so the rest are missing.
            if ($validator->errors()->isNotEmpty() || $this->isPrecognitive()) {
                return;
            }

            $validated = $validator->validated();
            $audience = CampaignAudienceEnum::from($validated['audience']);

            if (! $audience->isCustomer() || ! in_array(CampaignChannelEnum::Sms->value, $validated['channels'], true)) {
                return;
            }

            // The send dialog disables what the cap of the send day cannot cover;
            // the server refuses the same, since a request need not come from it.
            $draft = new NotificationCampaign([
                'body' => $validated['body'],
                'content' => $validated['content'] ?? [],
                'category' => NotificationCategoryEnum::from($validated['category']),
                'audience' => $audience,
                'filters' => $validated['filters'] ?? [],
                'scheduled_at' => $validated['schedule'] ? $validated['scheduled_at'] : null,
            ]);
            $draft->setRelation('creator', $this->user());

            if (app(CampaignSmsEstimator::class)->estimate($draft)->refusal !== null) {
                $validator->errors()->add('channels', __('api.sms_daily_cap_exceeded'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scheduled_at.after' => 'The scheduled time must be in the future.',
            'filters.user_uuids.required' => 'Choose at least one user to notify.',
            'filters.customer_uuids.required' => 'Choose at least one customer to notify.',
            'channels.required' => 'Choose at least one channel to send on.',
            'channels.min' => 'Choose at least one channel to send on.',
        ];
    }

    public function hasChannel(CampaignChannelEnum $channel): bool
    {
        $channels = $this->input('channels');

        return is_array($channels) && in_array($channel->value, $channels, true);
    }

    /**
     * The compose page keeps every mode's and every channel's fields mounted, so
     * drop what does not belong to the chosen audience or channels before the
     * rules run — otherwise a deselected channel's leftover subject would still
     * be validated and stored.
     */
    protected function prepareForValidation(): void
    {
        $audience = CampaignAudienceEnum::tryFrom((string) $this->input('audience'));

        if ($audience !== null) {
            $filters = $this->input('filters');

            $this->merge([
                'filters' => $audience->pruneFilters(is_array($filters) ? $filters : []),
            ]);
        }

        $channels = $this->input('channels');

        if (is_array($channels)) {
            $content = $this->input('content');

            $this->merge([
                'content' => CampaignChannelEnum::pruneContent(
                    is_array($content) ? $content : [],
                    CampaignChannelEnum::fromValues(array_map(strval(...), $channels)),
                ),
            ]);
        }
    }

    /**
     * A staff campaign keeps its free-form links; a customer campaign's links
     * are held to {@see CampaignLink}.
     */
    private function customerLinkRule(): ValidationRule|string
    {
        return CampaignAudienceEnum::tryFrom((string) $this->input('audience'))?->reachesCustomers()
            ? new CampaignLink
            : 'string';
    }
}
