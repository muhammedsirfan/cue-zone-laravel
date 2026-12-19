<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\FieldType;
use App\Models\CustomField;
use App\Models\ServiceType;
use Illuminate\Validation\Rule;

/** Validation, storage and display of a ticket's custom-field answers. */
final class CustomFields
{
    /**
     * Rules for the active fields, under `custom_fields.{key}`.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(ServiceType $type): array
    {
        $rules = [];

        foreach ($type->activeFields() as $field) {
            $path = "custom_fields.{$field->key}";
            $rules[$path] = $field->rules();

            if ($field->type === FieldType::MultiSelect) {
                $rules["{$path}.*"] = ['string', Rule::in($field->options ?? [])];
            }
        }

        return $rules;
    }

    /**
     * Keep only the answers the active fields define, keyed by field key.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function answers(ServiceType $type, array $input): array
    {
        return $type->activeFields()
            ->mapWithKeys(fn (CustomField $field): array => [$field->key => $input[$field->key] ?? null])
            ->reject(fn (mixed $value): bool => in_array($value, [null, '', []], true))
            ->all();
    }

    /**
     * Answers paired with their labels; a key no longer defined shows under
     * its key. With `$publicOnly`, only fields marked for the customer.
     *
     * @param  array<string, mixed>|null  $answers
     * @return list<array{label: string, value: string}>
     */
    public static function display(ServiceType $type, ?array $answers, bool $publicOnly = false): array
    {
        $fields = $type->allFields()->keyBy('key');

        return collect($answers ?? [])
            ->filter(fn (mixed $value, string $key): bool => ! $publicOnly || ($fields->get($key)->is_public ?? false))
            ->map(fn (mixed $value, string $key): array => [
                'label' => (string) ($fields->get($key)->label ?? $key),
                'value' => is_array($value) ? implode(', ', $value) : (is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value),
            ])->values()->all();
    }
}
