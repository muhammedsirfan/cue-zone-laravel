<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\FieldScope;
use App\Enums\FieldType;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\TemplateRequest;
use App\Models\ServiceTemplate;
use App\Models\TemplateField;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Service templates and the custom field builder (SRS FR-VN-3, FR-VN-4). */
final class TemplateController extends Controller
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
        return Inertia::render('vendor/templates/index', [
            'templates' => ServiceTemplate::query()->withCount(['fields'])->orderBy('name')->get()
                ->map(fn (ServiceTemplate $template): array => [
                    'uuid' => $template->uuid,
                    'name' => $template->name,
                    'description' => $template->description,
                    'status' => $template->status,
                    'fields_count' => $template->fields_count,
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(TemplateRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $template = ServiceTemplate::query()->create($request->safe()->only(['name', 'description', 'status']));
            $this->syncFields($template, $request->validated('fields') ?? []);
        });

        Toast::success('Template created.');

        return to_route('vendor.templates.index');
    }

    public function edit(ServiceTemplate $template): Response
    {
        return $this->form($template->load('fields'));
    }

    public function update(TemplateRequest $request, ServiceTemplate $template): RedirectResponse
    {
        DB::transaction(function () use ($request, $template): void {
            $template->update($request->safe()->only(['name', 'description', 'status']));
            $this->syncFields($template, $request->validated('fields') ?? []);
        });

        Toast::success('Template saved. Existing tickets keep the answers they were given.');

        return to_route('vendor.templates.index');
    }

    public function destroy(ServiceTemplate $template): RedirectResponse
    {
        $template->delete();

        Toast::success('Template removed. Its past tickets are kept.');

        return to_route('vendor.templates.index');
    }

    private function form(?ServiceTemplate $template): Response
    {
        return Inertia::render('vendor/templates/form', [
            'template' => $template instanceof ServiceTemplate ? [
                'uuid' => $template->uuid,
                'name' => $template->name,
                'description' => $template->description,
                'status' => $template->status === 1,
                'fields' => $template->fields->map(fn (TemplateField $field): array => [
                    ...$field->toSchema(),
                    'options' => implode("\n", $field->options ?? []),
                ]),
            ] : null,
            'fieldTypes' => FieldType::options(),
            'scopes' => array_map(fn (FieldScope $scope): array => ['label' => $scope->label(), 'value' => $scope->value], FieldScope::cases()),
        ]);
    }

    /**
     * Field keys are fixed at creation, so editing a label never orphans the
     * answers already stored under it. A field removed here disappears from new
     * tickets; old tickets still show its answer.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    private function syncFields(ServiceTemplate $template, array $fields): void
    {
        $existing = $template->fields()->get()->keyBy('uuid');
        $kept = [];
        $usedKeys = $existing->pluck('key')->all();

        foreach (array_values($fields) as $position => $input) {
            $type = FieldType::from($input['type']);
            $attributes = [
                'label' => $input['label'],
                'type' => $type,
                'scope' => $input['scope'],
                'is_required' => (bool) ($input['is_required'] ?? false),
                'options' => $type->hasOptions() ? self::splitOptions((string) $input['options']) : null,
                'help' => $input['help'] ?? null,
                'position' => $position,
            ];

            $field = isset($input['uuid']) ? $existing->get($input['uuid']) : null;

            if ($field instanceof TemplateField) {
                $field->update($attributes);
            } else {
                $key = $this->uniqueKey($input['label'], $usedKeys);
                $usedKeys[] = $key;
                $field = $template->fields()->create([...$attributes, 'key' => $key, 'vendor_id' => $template->vendor_id]);
            }

            $kept[] = $field->id;
        }

        $template->fields()->whereNotIn('id', $kept)->delete();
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
}
