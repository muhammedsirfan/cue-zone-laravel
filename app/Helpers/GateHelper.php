<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Contracts\Entity;
use App\Enums\ActionEnum;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

final class GateHelper
{
    public static function read(Entity $entity): Response
    {
        return self::authorize(ActionEnum::Read, $entity);
    }

    public static function create(Entity $entity): Response
    {
        return self::authorize(ActionEnum::Create, $entity);
    }

    public static function update(Entity $entity): Response
    {
        return self::authorize(ActionEnum::Update, $entity);
    }

    public static function delete(Entity $entity): Response
    {
        return self::authorize(ActionEnum::Delete, $entity);
    }

    public static function access(Entity $entity): Response
    {
        return self::authorize(ActionEnum::Access, $entity);
    }

    public static function manage(Entity $entity): Response
    {
        return self::authorize(ActionEnum::Manage, $entity);
    }

    private static function authorize(ActionEnum $action, Entity $entity): Response
    {
        return Gate::authorize($action->value.'.'.$entity->value);
    }
}
