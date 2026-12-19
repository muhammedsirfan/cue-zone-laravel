<?php

declare(strict_types=1);

namespace App\Support\Exports\Definitions;

use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;
use App\Models\User;
use App\Support\DataTable\Filters\DateRangeFilter;
use App\Support\DataTable\Filters\GlobalSearchFilter;
use App\Support\DisplayTime;
use App\Support\Exports\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Models\Audit;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * @extends TableExport<Audit>
 */
final class AuditsExport extends TableExport
{
    private const array EAGER = ['user'];

    public function key(): string
    {
        return 'audits';
    }

    public function label(): string
    {
        return __('ui.exports.tables.audits');
    }

    public function authorize(User $user): bool
    {
        return $user->can(FoundationEntity::Audits->key(ActionEnum::Read));
    }

    public function panels(): array
    {
        return [FoundationPanel::Admin];
    }

    public function mainUserOnly(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [
            AllowedFilter::exact('event'),
            AllowedFilter::partial('user.name'),
            AllowedFilter::partial('auditable_type'),
            AllowedFilter::exact('ip_address'),
            AllowedFilter::partial('tags'),
            AllowedFilter::callback('created_at', new DateRangeFilter(), 'created_at'),
            AllowedFilter::callback('search', new GlobalSearchFilter(['event', 'auditable_type', 'ip_address', 'tags']))->delimiter(''),
        ];
    }

    public function sorts(): array
    {
        return ['event', 'auditable_type', 'created_at'];
    }

    public function columns(): array
    {
        return [
            'created_at' => 'When',
            'user_name' => 'Actor',
            'event' => 'Event',
            'auditable_label' => 'Record',
            'changed_fields' => 'Changed',
            'ip_address' => 'IP Address',
            'tags' => 'Tags',
        ];
    }

    /**
     * @param  Audit  $record
     */
    public function row(Model $record): array
    {
        return [
            'event' => $record->event,
            'user_name' => data_get($record, 'user.name', 'System'),
            'auditable_type' => class_basename((string) $record->auditable_type),
            'auditable_id' => $record->auditable_id,
            'auditable_label' => class_basename((string) $record->auditable_type).' #'.$record->auditable_id,
            // Field names only — the values themselves can hold personal data.
            'changed_fields' => implode(', ', array_keys([...(array) $record->old_values, ...(array) $record->new_values])),
            'ip_address' => $record->getAttribute('ip_address'),
            'tags' => $record->tags,
            'created_at' => DisplayTime::iso($record->created_at),
        ];
    }

    /**
     * @return Builder<Audit>
     */
    public function base(User $user): Builder
    {
        return Audit::query()->with(self::EAGER);
    }
}
