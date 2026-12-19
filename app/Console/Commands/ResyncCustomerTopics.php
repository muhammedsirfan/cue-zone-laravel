<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Support\Fcm\FcmService;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Brings every customer device's FCM topics in line with its customer's current
 * consent. Devices registered before customer topics existed sit on the shared
 * staff `category-*` topics, whatever the customer agreed to; the reconcile
 * diffs against the stored topics, so it moves them onto `customer.*`. Run once
 * after deploying. Safe to repeat: a device already in step changes nothing.
 */
#[Description('Re-sync customer device topics with each customer\'s notification consent')]
#[Signature('customers:resync-topics')]
final class ResyncCustomerTopics extends Command
{
    public function handle(TopicSubscriber $topics, FcmService $fcm): int
    {
        // With push off the stored topics would change while Firebase is not told, and the two would diverge.
        if (! $fcm->isEnabled()) {
            $this->error('Push is disabled (push.enabled is false), so Firebase cannot be updated. Enable push and run this again.');

            return self::FAILURE;
        }

        $checked = 0;
        $changed = 0;
        $failed = 0;

        CustomerDevice::query()
            ->with(['customer' => static fn ($customer) => $customer->withTrashed()])
            ->chunkById(500, function (Collection $devices) use ($topics, &$checked, &$changed, &$failed): void {
                foreach ($devices as $device) {
                    $checked++;
                    $before = $device->topics ?? [];

                    try {
                        $customer = $device->customer;

                        if ($customer instanceof Customer) {
                            $topics->syncCustomerDevice($device, $customer, $device->token);
                        } else {
                            $device->forceFill(['topics' => $topics->unsubscribeDevice($device)])->save();
                        }
                    } catch (Throwable $throwable) {
                        report($throwable);
                        $failed++;

                        continue;
                    }

                    $after = $device->topics ?? [];
                    sort($before);
                    sort($after);

                    if ($before !== $after) {
                        $changed++;
                    }
                }
            });

        Log::info('Customer device topics re-synced.', ['devices' => $checked, 'changed' => $changed, 'failed' => $failed]);
        $this->info("{$checked} customer device(s) checked, {$changed} changed, {$failed} failed.");

        if ($failed > 0) {
            $this->error('Some devices could not be re-synced. Run this again once Firebase is reachable.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
