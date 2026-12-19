<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use App\Models\User;
use Generator;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everything the application holds about one person.
 *
 * JSON rather than the CSV/XLSX the admin tables use: an access response
 * is nested and multi-section, and `DataTableExport` is a flat column map over a
 * single query. Forcing it through there would mean one download per section.
 */
final class UserDataExporter
{
    /** @return array<string, mixed> */
    public function toArray(User $user): array
    {
        $data = [];

        foreach (PersonalDataRegistry::exporters() as $source) {
            $data[$source::personalDataLabel()] = iterator_to_array(
                $source::exportPersonalData($user),
                false,
            );
        }

        return [
            'format_version' => 1,
            'generated_at' => now()->toIso8601String(),
            'application' => config('app.name'),
            'subject' => $this->subject($user),
            'data' => $data,
        ];
    }

    public function stream(User $user): StreamedResponse
    {
        $sections = [];

        foreach (PersonalDataRegistry::exporters() as $source) {
            // Lazy, so no section is ever fully materialised.
            $sections[$source::personalDataLabel()] = LazyCollection::make(
                static fn (): Generator => yield from $source::exportPersonalData($user),
            );
        }

        return response()->streamJson([
            'format_version' => 1,
            'generated_at' => now()->toIso8601String(),
            'application' => config('app.name'),
            'subject' => $this->subject($user),
            'data' => $sections,
        ], 200, [
            'Content-Disposition' => 'attachment; filename="'.$this->filename($user).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function filename(User $user): string
    {
        return 'personal-data-'.$user->uuid.'-'.now()->format('Y-m-d').'.json';
    }

    /** @return array<string, mixed> */
    private function subject(User $user): array
    {
        return [
            'uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'locale' => $user->locale,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'roles' => $user->getRoleNames()->all(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
