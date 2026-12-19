<?php

declare(strict_types=1);

namespace App\Support\Search\Sources;

use App\Contracts\Entity;
use App\Contracts\SearchSource;
use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Models\Role;
use App\Models\User;
use App\Support\Search\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class RolesSearchSource implements SearchSource
{
    public function label(): string
    {
        return 'Roles';
    }

    public function entity(): Entity
    {
        return FoundationEntity::Roles;
    }

    /**
     * @return Builder<Role>
     */
    public function query(User $user, string $term): Builder
    {
        GateHelper::read(FoundationEntity::Roles);

        return Like::apply(Role::query()->notSystem()->forPanel($user->panel()), ['name'], $term)->orderBy('name');
    }

    /**
     * @param  Role  $record
     * @return array{label: string, description: ?string, url: string}
     */
    public function present(Model $record, User $user): array
    {
        return [
            'label' => $record->name,
            'description' => null,
            'url' => route($user->panelRouteName('roles.index'), ['filter[search]' => $record->name]),
        ];
    }
}
