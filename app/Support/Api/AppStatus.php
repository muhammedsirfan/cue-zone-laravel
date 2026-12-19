<?php

declare(strict_types=1);

namespace App\Support\Api;

/**
 * What the mobile app asks before it shows anything: is the server in
 * maintenance, is this build too old, and which server-side flags are on.
 * Everything comes from `config/mobile.php`, so it is an env change, not a
 * deploy.
 */
final readonly class AppStatus
{
    /**
     * @return array{
     *     maintenance: array{active: bool, message: string|null},
     *     platforms: array<string, array{min_version: string|null, latest_version: string|null, store_url: string|null}>,
     *     features: array<string, bool>
     * }
     */
    public function toArray(): array
    {
        return [
            'maintenance' => [
                'active' => (bool) config('mobile.maintenance.active', false),
                'message' => $this->string('mobile.maintenance.message'),
            ],
            'platforms' => $this->platforms(),
            'features' => $this->features(),
        ];
    }

    /** @return array<string, array{min_version: string|null, latest_version: string|null, store_url: string|null}> */
    private function platforms(): array
    {
        $platforms = [];

        foreach (array_keys((array) config('mobile.platforms', [])) as $platform) {
            $platforms[$platform] = [
                'min_version' => $this->string("mobile.platforms.{$platform}.min_version"),
                'latest_version' => $this->string("mobile.platforms.{$platform}.latest_version"),
                'store_url' => $this->string("mobile.platforms.{$platform}.store_url"),
            ];
        }

        return $platforms;
    }

    private function string(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array<string, bool> */
    private function features(): array
    {
        $flags = [];

        foreach (explode(',', (string) config('mobile.features', '')) as $pair) {
            $pair = mb_trim($pair);

            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode(':', $pair, 2), 2, 'true');

            $flags[mb_trim($name)] = filter_var(mb_trim($value), FILTER_VALIDATE_BOOLEAN);
        }

        return $flags;
    }
}
