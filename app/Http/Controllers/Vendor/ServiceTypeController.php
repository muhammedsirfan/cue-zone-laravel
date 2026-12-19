<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\FieldType;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\ServiceTypeRequest;
use App\Models\CustomField;
use App\Models\ServiceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Service types and their custom fields. A type is switched off, never
 * deleted, and the last active one cannot be switched off.
 */
final class ServiceTypeController extends Controller
{
    /**
     * One choice per line or per comma ("Charger, Bag" is two), without the
     * stray commas, blanks and repeats people type.
     *
     * @return list<string>
     */
    public static function splitOptions(string $options): array
    {
        $choices = array_map(fn (string $choice): string => mb_trim($choice, " \t,;"), preg_split('/[\r\n,]+/', $options) ?: []);

        return array_values(array_unique(array_filter($choices, fn (string $choice): bool => $choice !== '')));
    }

    public function index(): Response
    {
        return Inertia::render('vendor/service-types/index', [
            'serviceTypes' => ServiceType::query()
                ->withCount(['fields' => fn ($query) => $query->where('status', 1)])
                ->orderBy('name')->get()
                ->map(fn (ServiceType $type): array => [
                    'uuid' => $type->uuid,
                    'name' => $type->name,
                    'description' => $type->description,
                    'item_identifier_label' => $type->item_identifier_label,
                    'status' => $type->status,
                    'fields_count' => $type->fields_count,
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(ServiceTypeRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $type = ServiceType::query()->create([
                ...$request->safe()->only(['name', 'description', 'item_identifier_label', 'status']),
                'key' => $this->uniqueTypeKey((string) $request->validated('name')),
            ]);
            $this->syncFields($type, $request->validated('fields') ?? []);
        });

        Toast::success('Service type created.');

        return to_route('vendor.service-types.index');
    }

    public function edit(ServiceType $serviceType): Response
    {
        return $this->form($serviceType->load('fields'));
    }

    public function update(ServiceTypeRequest $request, ServiceType $serviceType): RedirectResponse
    {
        $active = (bool) $request->validated('status');

        if (! $active && $serviceType->status === 1 && ! ServiceType::query()->active()->whereKeyNot($serviceType->id)->exists()) {
            throw ValidationException::withMessages(['status' => 'Keep at least one service type switched on, or no ticket can be raised.']);
        }

        DB::transaction(function () use ($request, $serviceType): void {
            $serviceType->update($request->safe()->only(['name', 'description', 'item_identifier_label', 'status']));
            $this->syncFields($serviceType, $request->validated('fields') ?? []);
        });

        Toast::success('Service type saved. Existing tickets keep the answers they were given.');

        return to_route('vendor.service-types.index');
    }

    private function form(?ServiceType $type): Response
    {
        return Inertia::render('vendor/service-types/form', [
            'serviceType' => $type instanceof ServiceType ? [
                'uuid' => $type->uuid,
                'name' => $type->name,
                'description' => $type->description,
                'item_identifier_label' => $type->item_identifier_label,
                'status' => $type->status === 1,
                // Archived fields are kept for old tickets but no longer edited here.
                'fields' => $type->fields->where('status', 1)->values()->map(fn (CustomField $field): array => [
                    ...$field->toSchema(),
                    'options' => implode("\n", $field->options ?? []),
                ]),
            ] : null,
            'fieldTypes' => FieldType::options(),
        ]);
    }

    /**
     * Field keys are fixed at creation, so editing a label never orphans the
     * answers already stored under it. A field left out is archived: gone from
     * new tickets, still labelled on old ones.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    private function syncFields(ServiceType $type, array $fields): void
    {
        $existing = $type->fields()->get()->keyBy('uuid');
        $kept = [];
        $usedKeys = $existing->pluck('key')->all();

        foreach ($fields as $position => $input) {
            $field = isset($input['uuid']) ? $existing->get($input['uuid']) : null;
            // A field's type never changes once created.
            $fieldType = $field instanceof CustomField ? $field->type : FieldType::from($input['type']);
            $attributes = [
                'label' => $input['label'],
                'is_required' => (bool) ($input['is_required'] ?? false),
                'is_public' => (bool) ($input['is_public'] ?? false),
                'options' => $fieldType->hasOptions() ? self::splitOptions((string) $input['options']) : null,
                'help' => $input['help'] ?? null,
                'position' => $position,
                'status' => 1,
            ];

            if ($field instanceof CustomField) {
                $field->update($attributes);
            } else {
                $key = $this->uniqueKey($input['label'], $usedKeys);
                $usedKeys[] = $key;
                $field = $type->fields()->create([...$attributes, 'type' => $fieldType, 'key' => $key, 'vendor_id' => $type->vendor_id]);
            }

            $kept[] = $field->id;
        }

        $type->fields()->whereNotIn('id', $kept)->update(['status' => 0]);
    }

    /**
     * @param  list<string>  $used
     */
    private function uniqueKey(string $label, array $used): string
    {
        $base = Str::of($label)->snake()->replaceMatches('/[^a-z0-9_]/', '')->limit(50, '')->value() ?: 'field';
        $key = $base;

        for ($suffix = 2; in_array($key, $used, true); $suffix++) {
            $key = "{$base}_{$suffix}";
        }

        return $key;
    }

    private function uniqueTypeKey(string $name): string
    {
        $base = Str::of($name)->slug('_')->limit(34, '')->value() ?: 'type';
        $key = $base;

        for ($suffix = 2; ServiceType::query()->where('key', $key)->exists(); $suffix++) {
            $key = "{$base}_{$suffix}";
        }

        return $key;
    }
}
