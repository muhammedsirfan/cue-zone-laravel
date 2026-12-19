<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use Inertia\ScrollProp;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Models\Audit;

/**
 * Shapes a model's audit history for a detail ("show") page.
 *
 * Every auditable resource renders the same two things — a created/updated
 * summary card and a recent-changes list — so the shaping lives here once
 * rather than being re-implemented per controller.
 *
 * @see SecurityAudit for writing non-attribute audit rows.
 */
final class AuditTrail
{
    /**
     * How many recent audit rows a detail page lists.
     */
    public const int RECENT_LIMIT = 10;

    /**
     * The display name of an audit's actor, or null for a system write. The
     * actor is a morph to any authenticatable model, so `name` is read as an
     * attribute rather than assumed.
     */
    public static function actorName(?Model $actor): ?string
    {
        $name = $actor?->getAttribute('name');

        return is_string($name) ? $name : null;
    }

    /**
     * Who created and last updated the record, and when.
     *
     * The two lookups are scoped queries rather than a search over the recent
     * window from {@see self::recent()}: once a record has more than
     * {@see self::RECENT_LIMIT} audits its `created` entry falls out of that
     * window, and the summary would silently report the wrong author.
     *
     * Falls back to the model's own timestamps (and "System") for records
     * written outside a request — a seeder, a console command, `saveQuietly()`.
     *
     * @return array{created: array{user_name: string, at: ?string}, updated: array{user_name: string, at: ?string}}
     */
    public static function summary(Auditable&Model $model): array
    {
        $created = $model->audits()->with('user')->where('event', 'created')->latest('id')->first();
        $updated = $model->audits()->with('user')->where('event', 'updated')->latest('id')->first();

        return [
            'created' => [
                'user_name' => self::actorName($created?->user) ?? 'System',
                'at' => ($created?->created_at ?? $model->created_at)?->toIso8601String(),
            ],
            'updated' => [
                'user_name' => self::actorName($updated?->user) ?? 'System',
                'at' => ($updated?->created_at ?? $model->updated_at)?->toIso8601String(),
            ],
        ];
    }

    /**
     * The most recent audit rows, each with its field-level changes flattened
     * into display-ready strings.
     *
     * @return list<array<string, mixed>>
     */
    public static function recent(Auditable&Model $model, int $limit = self::RECENT_LIMIT): array
    {
        return $model->audits()
            ->with('user')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(static fn (Audit $audit): array => [
                'id' => $audit->id,
                'event' => $audit->event,
                'user_name' => self::actorName($audit->user) ?? 'System',
                'modified' => collect($audit->getModified())
                    ->map(static fn (array $change, string $field): array => [
                        'field' => $field,
                        'old' => self::stringify($change['old'] ?? null),
                        'new' => self::stringify($change['new'] ?? null),
                    ])
                    ->values()
                    ->all(),
                'ip_address' => $audit->ip_address,
                'created_at' => $audit->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * A model's audit rows, newest first, for a "Load more" list.
     *
     * Only who did what and when is sent: the IP address and the changed
     * values stay in the audit log.
     *
     * @return ScrollProp<mixed>
     */
    public static function paged(Auditable&Model $model, string $pageName = 'audits_page'): ScrollProp
    {
        return PagedActivity::query(
            $model->audits()->with('user')->latest('id'),
            $pageName,
            static fn (Audit $audit): array => [
                'id' => $audit->id,
                'event' => $audit->event,
                'user_name' => self::actorName($audit->user) ?? 'System',
                'created_at' => $audit->created_at?->toIso8601String(),
            ],
            'id',
        );
    }

    /**
     * Renders an audited value as a display string. Booleans and arrays would
     * otherwise cast to "1"/"" and "Array".
     */
    private static function stringify(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return json_encode($value);
        }

        return (string) $value;
    }
}
