<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Validation\Rule;

/** The kinds of custom field a vendor can add to a service template. */
enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case MultiSelect = 'multiselect';
    case Checkbox = 'checkbox';
    case Phone = 'phone';
    case Email = 'email';

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type): array => ['label' => $type->label(), 'value' => $type->value], self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Short text',
            self::Textarea => 'Long text',
            self::Number => 'Number',
            self::Date => 'Date',
            self::Select => 'Dropdown (one)',
            self::MultiSelect => 'Dropdown (many)',
            self::Checkbox => 'Yes / no',
            self::Phone => 'Phone',
            self::Email => 'Email',
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Select, self::MultiSelect], true);
    }

    /**
     * Validation for a value of this type.
     *
     * @param  list<string>  $options
     * @return list<mixed>
     */
    public function rules(bool $required, array $options): array
    {
        $presence = $required && $this !== self::Checkbox ? 'required' : 'nullable';

        return match ($this) {
            self::Text => [$presence, 'string', 'max:255'],
            self::Textarea => [$presence, 'string', 'max:5000'],
            self::Number => [$presence, 'numeric'],
            self::Date => [$presence, 'date'],
            self::Select => [$presence, 'string', Rule::in($options)],
            self::MultiSelect => [$presence, 'array', $required ? 'min:1' : 'min:0'],
            self::Checkbox => $required ? ['accepted'] : ['nullable', 'boolean'],
            self::Phone => [$presence, 'string', 'max:32'],
            self::Email => [$presence, 'email', 'max:255'],
        };
    }
}
