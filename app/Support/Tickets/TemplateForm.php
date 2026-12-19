<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\FieldScope;
use App\Enums\FieldType;
use App\Models\ServiceTemplate;
use App\Models\TemplateField;

/** Validation and storage of a template's custom-field answers. */
final class TemplateForm
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(ServiceTemplate $template, bool $withDeviceFields = true): array
    {
        $rules = [];

        foreach ($template->fields as $field) {
            if ($field->scope === FieldScope::Device && ! $withDeviceFields) {
                continue;
            }

            $path = "{$field->scope->value}.{$field->key}";
            $rules[$path] = $field->rules();

            if ($field->type === FieldType::MultiSelect) {
                $rules["{$path}.*"] = ['string', \Illuminate\Validation\Rule::in($field->options ?? [])];
            }
        }

        return $rules;
    }

    /**
     * Keep only the answers the template defines, keyed by field key.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function answers(ServiceTemplate $template, FieldScope $scope, array $input): array
    {
        return $template->fieldsFor($scope)
            ->mapWithKeys(fn (TemplateField $field): array => [$field->key => $input[$field->key] ?? null])
            ->reject(fn (mixed $value): bool => in_array($value, [null, '', []], true))
            ->all();
    }

    /**
     * Answers paired with their labels, for display; keys no longer on the
     * template still show, under their key.
     *
     * @param  array<string, mixed>|null  $answers
     * @return list<array{label: string, value: string}>
     */
    public static function display(ServiceTemplate $template, ?array $answers): array
    {
        $labels = $template->fields->pluck('label', 'key');

        return collect($answers ?? [])->map(fn (mixed $value, string $key): array => [
            'label' => (string) ($labels[$key] ?? $key),
            'value' => is_array($value) ? implode(', ', $value) : (is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value),
        ])->values()->all();
    }
}
