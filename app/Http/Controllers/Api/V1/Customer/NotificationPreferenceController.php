<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\UpdateNotificationPreferencesRequest;
use App\Http\Resources\Customer\NotificationPreferenceResource;
use App\Jobs\SyncCustomerTopicsJob;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Support\Api\CurrentCustomer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * The signed-in customer's channel and category switches. Self-scoped, so there
 * is no policy check.
 */
final class NotificationPreferenceController extends Controller
{
    /**
     * Every switch the customer has, with the default for any they never set.
     */
    public function show(Request $request): AnonymousResourceCollection
    {
        return $this->respond(CurrentCustomer::of($request));
    }

    /**
     * Change one or more switches; the others keep theirs. Repeating the same
     * request changes nothing. Security cannot be turned off.
     */
    public function update(UpdateNotificationPreferencesRequest $request): AnonymousResourceCollection
    {
        $customer = CurrentCustomer::of($request);
        $changes = $request->changes();

        DB::transaction(function () use ($customer, $changes): void {
            foreach ($changes as $change) {
                // createOrFirst survives a concurrent request creating the row first.
                $preference = CustomerNotificationPreference::query()->createOrFirst([
                    'customer_id' => $customer->getKey(),
                    'channel' => $change['channel']->value,
                    'category' => $change['category']->value,
                ], ['enabled' => $change['enabled'], 'changed_at' => now()]);

                if ($preference->enabled !== $change['enabled']) {
                    $preference->forceFill(['enabled' => $change['enabled'], 'changed_at' => now()])->save();
                }
            }
        });

        // Topics follow push consent, and the sync survives a Firebase outage because it is queued.
        if (collect($changes)->contains(static fn (array $change): bool => $change['channel'] === CampaignChannelEnum::Fcm)) {
            SyncCustomerTopicsJob::dispatch($customer->getKey());
        }

        return $this->respond($customer);
    }

    private function respond(Customer $customer): AnonymousResourceCollection
    {
        $stored = $customer->notificationPreferences()->get()->mapWithKeys(
            static fn (CustomerNotificationPreference $preference): array => [
                "{$preference->getRawOriginal('channel')}.{$preference->getRawOriginal('category')}" => $preference->enabled,
            ],
        );

        $rows = [];

        foreach (NotificationCategoryEnum::cases() as $category) {
            foreach ($category->channels() as $channel) {
                $rows[] = [
                    'channel' => $channel,
                    'category' => $category,
                    'enabled' => $category->isOptOutable()
                        ? $stored->get("{$channel->value}.{$category->value}", $category->customerDefault())
                        : true,
                ];
            }
        }

        return NotificationPreferenceResource::collection($rows);
    }
}
