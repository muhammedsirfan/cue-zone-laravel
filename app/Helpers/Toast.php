<?php

declare(strict_types=1);

namespace App\Helpers;

use Inertia\Inertia;

/**
 * Flash toast notifications to the frontend via Inertia's flash mechanism,
 * consumed by the `use-flash-toast` hook. Keeps controllers free of the verbose
 * `Inertia::flash('toast', [...])` array shape.
 */
final class Toast
{
    /**
     * @param  array{label: string, url: string, method?: 'get'|'patch'|'post', data?: array<string, mixed>}|null  $action
     */
    public static function success(string $message, ?array $action = null): void
    {
        self::toast('success', $message, $action);
    }

    /**
     * @param  array{label: string, url: string, method?: 'get'|'patch'|'post', data?: array<string, mixed>}|null  $action
     */
    public static function error(string $message, ?array $action = null): void
    {
        self::toast('error', $message, $action);
    }

    /**
     * @param  array{label: string, url: string, method?: 'get'|'patch'|'post', data?: array<string, mixed>}|null  $action
     */
    public static function warning(string $message, ?array $action = null): void
    {
        self::toast('warning', $message, $action);
    }

    /**
     * @param  array{label: string, url: string, method?: 'get'|'patch'|'post', data?: array<string, mixed>}|null  $action
     */
    public static function info(string $message, ?array $action = null): void
    {
        self::toast('info', $message, $action);
    }

    /**
     * The optional action renders a button that visits `url` (GET unless `method` says otherwise; `data` is the body of a non-GET).
     *
     * @param  'success'|'error'|'warning'|'info'  $type
     * @param  array{label: string, url: string, method?: 'get'|'patch'|'post', data?: array<string, mixed>}|null  $action
     */
    public static function toast(string $type, string $message, ?array $action = null): void
    {
        $payload = ['type' => $type, 'message' => $message];

        if ($action !== null) {
            $payload['action'] = $action;
        }

        Inertia::flash('toast', $payload);
    }
}
