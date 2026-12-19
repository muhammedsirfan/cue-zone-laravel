<?php

declare(strict_types=1);

namespace App\Support\Exports\Definitions;

use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Enums\StatusEnum;
use App\Models\User;
use App\Support\DataTable\Filters\GlobalSearchFilter;
use App\Support\DisplayTime;
use App\Support\Exports\TableExport;
use App\Support\Panels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;

/**
 * @extends TableExport<User>
 */
final class UsersExport extends TableExport
{
    public function key(): string
    {
        return 'users';
    }

    public function label(): string
    {
        return __('ui.exports.tables.users');
    }

    public function authorize(User $user): bool
    {
        return $user->can(FoundationEntity::Users->key(ActionEnum::Read));
    }

    public function panels(): array
    {
        return Panels::all();
    }

    public function mainUserOnly(): bool
    {
        return true;
    }

    public function filters(): array
    {
        return [
            AllowedFilter::partial('name'),
            AllowedFilter::partial('email'),
            AllowedFilter::exact('status'),
            AllowedFilter::callback('search', new GlobalSearchFilter(['name', 'email']))->delimiter(''),
        ];
    }

    public function sorts(): array
    {
        return [AllowedSort::field('name'), AllowedSort::field('email'), AllowedSort::field('created_at'), 'id'];
    }

    public function columns(): array
    {
        return [
            'name' => 'Name',
            'email' => 'Email',
            'role' => 'Role',
            'status' => 'Status',
            'created_at' => 'Created',
        ];
    }

    /**
     * @param  User  $record
     */
    public function row(Model $record): array
    {
        return [
            'name' => $record->name,
            'email' => $record->email,
            'role' => $record->getRoleNames()->first(),
            'status' => $record->status === StatusEnum::Enabled->value ? 'Active' : 'Disabled',
            'created_at' => DisplayTime::iso($record->created_at),
        ];
    }

    /**
     * Scoped exactly as the Users table is, so an export never holds a row the
     * viewer could not see on screen.
     *
     * @return Builder<User>
     */
    public function base(User $user): Builder
    {
        return User::query()->with('roles')->visibleTo($user);
    }
}
