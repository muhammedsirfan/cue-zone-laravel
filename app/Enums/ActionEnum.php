<?php

declare(strict_types=1);

namespace App\Enums;

enum ActionEnum: string
{
    case Create = 'create';
    case Read = 'read';
    case Update = 'update';
    case Delete = 'delete';
    case Access = 'access';
    case Manage = 'manage';
    case Impersonate = 'impersonate';

    public const array COLUMN_ORDER = [
        self::Create,
        self::Read,
        self::Update,
        self::Delete,
        self::Access,
        self::Manage,
        self::Impersonate,
    ];

    public static function common(): array
    {
        return [
            self::Create,
            self::Read,
            self::Update,
            self::Delete,
        ];
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function kind(): string
    {
        return match ($this) {
            self::Create, self::Read, self::Update, self::Delete => 'Records',
            self::Access, self::Manage, self::Impersonate => 'Special',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Create => 'Add new records.',
            self::Read => 'See the list and open records.',
            self::Update => 'Change existing records.',
            self::Delete => 'Remove records, and restore them from Trash where a table has one.',
            self::Access => 'Reach a section of the app. Grants no records on its own.',
            self::Manage => 'Full control of a system area, beyond the record actions.',
            self::Impersonate => 'Sign in as another user to see what they see.',
        };
    }
}
