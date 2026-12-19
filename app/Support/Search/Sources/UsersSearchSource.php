<?php

declare(strict_types=1);

namespace App\Support\Search\Sources;

use App\Contracts\Entity;
use App\Contracts\SearchSource;
use App\Enums\FoundationEntity;
use App\Models\User;
use App\Support\Search\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class UsersSearchSource implements SearchSource
{
    public function label(): string
    {
        return 'Users';
    }

    public function entity(): Entity
    {
        return FoundationEntity::Users;
    }

    /**
     * @return Builder<User>
     */
    public function query(User $user, string $term): Builder
    {
        return Like::apply(User::query()->visibleTo($user), ['name', 'email'], $term)->orderBy('name');
    }

    /**
     * @param  User  $record
     * @return array{label: string, description: ?string, url: string}
     */
    public function present(Model $record, User $user): array
    {
        return [
            'label' => $record->name,
            'description' => $record->email,
            'url' => route($user->panelRouteName('users.index'), ['filter[search]' => $record->email]),
        ];
    }
}
