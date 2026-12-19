<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Support\Audit\CommandSafeUrlResolver;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

final class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    public function register(): void
    {
        Telescope::night();

        $isLocal = $this->app->environment('local');

        Telescope::filter(function (IncomingEntry $entry) use ($isLocal): bool {
            if ($isLocal) {
                return true;
            }
            if ($entry->isReportableException()) {
                return true;
            }
            if ($entry->isFailedRequest()) {
                return true;
            }
            if ($entry->isFailedJob()) {
                return true;
            }
            if ($entry->isScheduledTask()) {
                return true;
            }

            return $entry->hasMonitoredTag();
        });
    }

    public function boot(): void
    {
        parent::boot();

        // Read in boot(), not register(): the project's additions fold into config
        // during FoundationServiceProvider::register().
        $this->hideSensitiveRequestDetails();
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate(): void
    {
        // Not "the oldest user": soft-deleting the first account promoted the
        // next-oldest — possibly a delegated sub-user — to a full request dump.
        Gate::define('viewTelescope', fn (User $user): bool => $user->isSuperAdmin());
    }

    private function hideSensitiveRequestDetails(): void
    {
        Telescope::hideRequestParameters(config('telescope.hidden.parameters', []));

        // Symfony lowercases header names, and Telescope compares them verbatim.
        Telescope::hideRequestHeaders(array_map(strtolower(...), config('telescope.hidden.headers', [])));

        Telescope::hideResponseParameters(config('telescope.hidden.response', []));

        // hideRequestParameters only covers the payload; the recorded uri keeps the
        // query string. Tag callbacks run on every entry before the filters.
        $hiddenParameters = config('telescope.hidden.parameters', []);

        Telescope::tag(function (IncomingEntry $entry) use ($hiddenParameters): array {
            if ($entry->type === EntryType::REQUEST && is_string($entry->content['uri'] ?? null)) {
                $entry->content['uri'] = CommandSafeUrlResolver::maskQuery($entry->content['uri'], $hiddenParameters);
            }

            return [];
        });
    }
}
