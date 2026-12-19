<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\VoiceAgentDriver;
use App\Support\Billing\Gateways\FakeGateway;
use App\Support\Billing\Gateways\OffGateway;
use App\Support\Tenancy\VendorContext;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * This project's own service registrations: container bindings, policies for
 * project models, event listeners.
 *
 * The framework wiring the foundation ships lives in
 * {@see FoundationServiceProvider}, which boots first — leaving this file free
 * to be yours, so a foundation upgrade never touches it.
 */
final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(VendorContext::class);

        // Same shape as the foundation's SMS binding: a misconfigured
        // VOICE_DRIVER fails loudly instead of silently dropping calls.
        $this->app->singleton(VoiceAgentDriver::class, function (Application $app): VoiceAgentDriver {
            $name = (string) config('project.voice.driver');
            $class = config("project.voice.drivers.{$name}");

            $driver = is_string($class) && class_exists($class) ? $app->make($class) : null;

            return $driver instanceof VoiceAgentDriver
                ? $driver
                : throw new InvalidArgumentException("VOICE_DRIVER `{$name}` is not a driver in config/project/voice.php that implements ".VoiceAgentDriver::class.'.');
        });

        $this->app->singleton(PaymentGateway::class, fn (Application $app): PaymentGateway => match ((string) config('project.billing.gateway')) {
            'off' => new OffGateway,
            // Pays without taking money, so it must never answer in production.
            'fake' => $app->isProduction() ? throw new InvalidArgumentException('PAYMENT_GATEWAY=fake is not allowed in production.') : new FakeGateway,
            default => throw new InvalidArgumentException('PAYMENT_GATEWAY must be `off` or `fake` until a real provider driver is added.'),
        });
    }

    public function boot(): void
    {
        //
    }
}
