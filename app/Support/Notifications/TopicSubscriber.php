<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\RetryTopicUnsubscribe;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Fcm\FcmService;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps a device's FCM topic subscriptions in step with its owner's
 * notification preferences.
 *
 * Topics mirror categories, and the SERVER decides which ones a device belongs
 * to — a client-supplied topic list would let a device subscribe itself to a
 * category its owner had opted out of, routing a topic campaign straight around
 * the preference table.
 */
final readonly class TopicSubscriber
{
    public function __construct(private FcmService $fcm) {}

    /**
     * The topics this user's devices should currently be subscribed to.
     *
     * @return array<int, string>
     */
    public function topicsFor(User $user): array
    {
        $topics = [];

        foreach (NotificationCategoryEnum::topicable() as $category) {
            $accepted = User::query()
                ->whereKey($user->getKey())
                ->acceptsNotification(CampaignChannelEnum::Fcm, $category)
                ->exists();

            if ($accepted) {
                $topics[] = $category->topic();
            }
        }

        return $topics;
    }

    /**
     * The topics a customer's devices belong to. Customer topics are separate
     * from staff ones, so a staff topic campaign never reaches a customer, and
     * each one needs the customer's consent on push (marketing is opt-in). A
     * disabled or erased account belongs to none.
     *
     * @return array<int, string>
     */
    public function topicsForCustomer(Customer $customer): array
    {
        if (! $customer->isActive()) {
            return [];
        }

        $topics = [];

        foreach (NotificationCategoryEnum::topicable() as $category) {
            if ($customer->acceptsNotificationOn(CampaignChannelEnum::Fcm, $category)) {
                $topics[] = $category->customerTopic();
            }
        }

        return $topics;
    }

    /**
     * Reconcile one device against its owner's preferences, and record the
     * result so pruning knows what to unsubscribe later.
     *
     * @param  string|null  $previousToken  The token this device had before, when it
     *                                      rotated — its old subscriptions live there, not on the new one.
     */
    public function syncDevice(UserDevice $device, User $user, ?string $previousToken = null): void
    {
        $this->reconcile($device, $this->topicsFor($user), $previousToken);
    }

    /**
     * The customer counterpart of {@see self::syncDevice()}.
     */
    public function syncCustomerDevice(CustomerDevice $device, Customer $customer, ?string $previousToken = null): void
    {
        $this->withCustomerLock($customer, fn () => $this->reconcileCustomerDevice(
            $device,
            $this->topicsForCustomer($customer),
            $previousToken,
        ));
    }

    public function syncCustomer(Customer $customer): void
    {
        $this->withCustomerLock($customer, function () use ($customer): void {
            $topics = $this->topicsForCustomer($customer);

            $customer->devices()->each(
                fn (CustomerDevice $device) => $this->reconcileCustomerDevice($device, $topics, $device->token),
            );
        });
    }

    public function syncUser(User $user): void
    {
        $user->devices()->each(
            fn (UserDevice $device) => $this->syncDevice($device, $user, $device->token),
        );
    }

    /**
     * Drop a device's subscriptions. Without this the topic keeps delivering to
     * a token nobody owns any more.
     *
     * @return array<int, string> The topics Firebase refused to unsubscribe, which the token still holds.
     */
    public function unsubscribeDevice(UserDevice|CustomerDevice $device): array
    {
        if (! $this->fcm->isEnabled()) {
            return [];
        }

        return $this->fcm->syncTopics($device->token, [], $device->topics ?? []);
    }

    /**
     * Unsubscribe a device whose row is about to go. A refused topic has no row
     * left to record it on, so it is retried from a queued job instead.
     */
    public function releaseDevice(UserDevice|CustomerDevice $device): void
    {
        $stuck = $this->unsubscribeDevice($device);

        if ($stuck !== []) {
            RetryTopicUnsubscribe::dispatch($device->token, $stuck);
        }
    }

    /**
     * Every topic a customer device could hold, customer or staff. A token can
     * arrive from a device another customer (or a staff member) signed out of
     * without deleting, so what this row stored says nothing about what Firebase
     * holds for the token; the unwanted ones are removed whatever the row says.
     *
     * @return array<int, string>
     */
    private function knownTopics(): array
    {
        return array_merge(...array_map(
            static fn (NotificationCategoryEnum $category): array => [$category->customerTopic(), $category->topic()],
            NotificationCategoryEnum::topicable(),
        ));
    }

    /**
     * @param  array<int, string>  $desired
     */
    private function reconcileCustomerDevice(CustomerDevice $device, array $desired, ?string $previousToken): void
    {
        if (! $this->fcm->isEnabled()) {
            return;
        }

        $current = $previousToken === $device->token ? ($device->topics ?? []) : [];

        // A refused subscribe is left out and a refused unsubscribe that the row
        // held stays in, so the next sync retries instead of trusting a lie.
        $stuck = [];

        foreach (array_diff($this->knownTopics(), $desired) as $topic) {
            if ($this->fcm->unsubscribeFromTopic($topic, [$device->token]) !== [] && in_array($topic, $current, true)) {
                $stuck[] = $topic;
            }
        }

        $refused = [];

        foreach (array_diff($desired, $current) as $topic) {
            if ($this->fcm->subscribeToTopic($topic, [$device->token]) !== []) {
                $refused[] = $topic;
            }
        }

        $device->forceFill(['topics' => [...array_values(array_diff($desired, $refused)), ...$stuck]])->save();
    }

    /**
     * One writer per customer at a time, so a registration, the queued sync and
     * a resync cannot save stored topics out of order.
     *
     * @param  Closure(): void  $callback
     */
    private function withCustomerLock(Customer $customer, Closure $callback): void
    {
        Cache::lock("customer-topics:{$customer->getKey()}", 60)->block(15, $callback);
    }

    /**
     * @param  array<int, string>  $desired
     */
    private function reconcile(UserDevice|CustomerDevice $device, array $desired, ?string $previousToken): void
    {
        // With push off Firebase is told nothing, so the stored topics must not
        // change either: they record what Firebase holds, and a later sync
        // diffs against them.
        if (! $this->fcm->isEnabled()) {
            return;
        }

        // A rotated token is a different device to Firebase: it starts with no
        // subscriptions, so everything desired has to be added afresh.
        $current = $previousToken === $device->token ? ($device->topics ?? []) : [];

        $held = $this->fcm->syncTopics($device->token, $desired, $current);

        $device->forceFill(['topics' => $held])->save();
    }
}
