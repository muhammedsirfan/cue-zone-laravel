<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Http\Requests\BaseFormRequest;
use App\Models\SavedTableView;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates a saved view on create (POST) and on rename, share or overwrite (PATCH).
 *
 * The state is only ever URL state the user could already produce, so its shape
 * and size are what is checked, not what it filters on: the table drops any
 * name it does not allow when the view is read back.
 */
final class SavedTableViewRequest extends BaseFormRequest
{
    private const int MAX_STATE_BYTES = 8192;

    private const int MAX_VIEWS_PER_TABLE = 50;

    private const string KEY_PATTERN = '/^[A-Za-z0-9_.\-]{1,64}$/';

    /**
     * A view is stamped with the owner's panel, which is what fences a shared
     * one in. A user with no panel has nothing to fence it with, so they cannot
     * save one. Changing an existing view is the owner's alone.
     */
    public function authorize(): bool
    {
        $view = $this->route('savedTableView');

        if ($view instanceof SavedTableView) {
            return Gate::allows('update', $view);
        }

        return $this->user()?->panel() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $existing = $this->route('savedTableView');
        $updating = $existing instanceof SavedTableView;
        $presence = $updating ? 'sometimes' : 'required';

        return [
            'table_key' => $updating ? [] : ['required', 'string', 'max:120', 'regex:/^[a-z0-9_.-]+$/'],
            'name' => [
                $presence,
                'string',
                'max:60',
                Rule::unique('saved_table_views', 'name')
                    ->where('user_id', $this->user()->id)
                    ->where('panel', $updating ? $existing->panel : $this->user()->panel()?->value)
                    ->where('table_key', $updating ? $existing->table_key : $this->input('table_key'))
                    ->ignore($existing?->id),
                fn (string $attribute, mixed $value, Closure $fail) => $this->withinViewLimit($existing, $fail),
            ],
            'is_shared' => ['sometimes', 'boolean'],
            'state' => [$presence, 'array:filter,tab,sort,perPage,columns,cardFields', $this->withinStateSize(...)],
            'state.filter' => ['nullable', 'array', 'max:30', $this->withSafeKeys(...)],
            'state.filter.*' => [$this->stringOrFlatList(...)],
            'state.filter.*.*' => ['string', 'max:255'],
            'state.tab' => ['nullable', 'array', 'max:30', $this->withSafeKeys(...)],
            'state.tab.*' => [$this->stringOrFlatList(...)],
            'state.tab.*.*' => ['string', 'max:255'],
            'state.sort' => ['nullable', 'string', 'max:255'],
            'state.perPage' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'state.columns' => ['nullable', 'array', 'max:100', $this->withSafeKeys(...)],
            'state.columns.*' => ['boolean'],
            'state.cardFields' => ['nullable', 'array', 'max:50'],
            'state.cardFields.*' => ['string', 'max:64'],
        ];
    }

    /**
     * A per-user cap keeps shared lists readable and the table small; the unique
     * name rule alone allows unbounded names.
     */
    private function withinViewLimit(?SavedTableView $existing, Closure $fail): void
    {
        if ($existing instanceof SavedTableView) {
            return;
        }

        $count = SavedTableView::query()
            ->where('user_id', $this->user()->id)
            ->where('panel', $this->user()->panel()?->value)
            ->where('table_key', $this->input('table_key'))
            ->count();

        if ($count >= self::MAX_VIEWS_PER_TABLE) {
            $fail('You have reached the limit of '.self::MAX_VIEWS_PER_TABLE.' saved views for this table.');
        }
    }

    private function withinStateSize(string $attribute, mixed $value, Closure $fail): void
    {
        if (mb_strlen((string) json_encode($value)) > self::MAX_STATE_BYTES) {
            $fail('The view is too large.');
        }
    }

    private function withSafeKeys(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (array_keys((array) $value) as $key) {
            if (preg_match(self::KEY_PATTERN, (string) $key) !== 1) {
                $fail("The {$attribute} has an invalid key.");

                return;
            }
        }
    }

    private function stringOrFlatList(string $attribute, mixed $value, Closure $fail): void
    {
        $flat = is_array($value) && array_is_list($value);

        if (! is_string($value) && ! $flat) {
            $fail("The {$attribute} must be text or a list of text.");
        }
    }
}
