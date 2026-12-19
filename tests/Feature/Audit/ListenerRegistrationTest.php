<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;

// Laravel scans `app/Listeners` and binds every `handle*` method it finds. The
// foundation also binds them explicitly, so with discovery on every listener ran
// twice and each security audit was written twice over. `bootstrap/app.php`
// disables discovery; this is what notices if that is ever undone.

/** @return list<string> every class-based binding for an event, normalised. */
function listenerBindings(string $event): array
{
    $dispatcher = Event::getFacadeRoot();
    $property = new ReflectionClass($dispatcher)->getProperty('listeners');

    $bindings = [];

    foreach ($property->getValue($dispatcher)[$event] ?? [] as $listener) {
        if (is_array($listener) && isset($listener[0]) && is_string($listener[0])) {
            $bindings[] = $listener[0].'@'.($listener[1] ?? 'handle');
        } elseif (is_string($listener)) {
            $bindings[] = $listener;
        }
    }

    return $bindings;
}

it('binds each authentication listener exactly once', function (string $event): void {
    $bindings = listenerBindings($event);

    expect($bindings)->toEqual(array_unique($bindings));
})->with([Login::class, Failed::class]);
