<?php

declare(strict_types=1);

namespace App\Traits;

use App\Contracts\Entity;
use App\Enums\ActionEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Platform billing records (industries, plans, offers, vendors) belong to the
 * Super Admin side only: a vendor user never reaches one, whatever permission
 * names their role carries.
 */
trait AuthorizesPlatformRecords
{
    abstract protected function entity(): Entity;

    final public function view(User $user, Model $record): bool
    {
        return $this->allows($user, ActionEnum::Read);
    }

    final public function update(User $user, Model $record): bool
    {
        return $this->allows($user, ActionEnum::Update);
    }

    final public function delete(User $user, Model $record): bool
    {
        return $this->allows($user, ActionEnum::Delete);
    }

    private function allows(User $user, ActionEnum $action): bool
    {
        return ! $user->isVendorUser() && $user->can($this->entity()->key($action));
    }
}
