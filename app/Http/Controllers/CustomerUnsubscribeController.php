<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SyncCustomerTopicsJob;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * Unsubscribe a customer from a campaign email. Same contract as
 * {@see NotificationUnsubscribeController}: a GET only shows a button, the POST
 * (the button or a mail client's one-click request) records the opt-out, and a
 * customer who is gone gets the same pages with nothing written.
 *
 * Honoured for a blocked customer too, so unblocking them does not resume
 * marketing they asked to stop.
 */
final class CustomerUnsubscribeController extends Controller
{
    public function show(Request $request, string $customer, string $channel, string $category): View
    {
        [$channelCase, $categoryCase] = $this->resolve($channel, $category);

        $this->useLocaleOf($this->find($customer));

        return view('notifications.unsubscribe', [
            'done' => false,
            'what' => mb_strtolower("{$categoryCase->label()} {$channelCase->label()}"),
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(string $customer, string $channel, string $category): View
    {
        [$channelCase, $categoryCase] = $this->resolve($channel, $category);

        $model = $this->find($customer);
        $this->useLocaleOf($model);

        if ($model instanceof Customer) {
            CustomerNotificationPreference::query()->updateOrCreate(
                ['customer_id' => $model->id, 'channel' => $channelCase->value, 'category' => $categoryCase->value],
                ['enabled' => false, 'changed_at' => now()],
            );

            if ($channelCase === CampaignChannelEnum::Fcm) {
                SyncCustomerTopicsJob::dispatch($model->getKey());
            }
        }

        return view('notifications.unsubscribe', [
            'done' => true,
            'what' => mb_strtolower("{$categoryCase->label()} {$channelCase->label()}"),
            'action' => null,
        ]);
    }

    /**
     * @return array{0: CampaignChannelEnum, 1: NotificationCategoryEnum}
     */
    private function resolve(string $channel, string $category): array
    {
        $channelCase = CampaignChannelEnum::tryFrom($channel);
        $categoryCase = NotificationCategoryEnum::tryFrom($category);

        abort_if($channelCase === null || $categoryCase === null, 404);
        abort_unless($categoryCase->isOptOutable(), 422, 'This category cannot be turned off.');

        return [$channelCase, $categoryCase];
    }

    private function find(string $uuid): ?Customer
    {
        return Customer::query()->where('uuid', $uuid)->whereNull('erased_at')->first();
    }

    private function useLocaleOf(?Customer $customer): void
    {
        if ($customer instanceof Customer) {
            App::setLocale($customer->preferredLocale());
        }
    }
}
