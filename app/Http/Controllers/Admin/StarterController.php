<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\VendorPermission;
use App\Models\Industry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class StarterController
{
    public function index(): View
    {
        return view('starter', [
            'industries' => Industry::query()->orderBy('name')->get(),
            'permissions' => VendorPermission::cases(),
        ]);
    }

    public function save(Request $request, Industry $industry): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'identifier' => ['required', 'string', 'max:50'],
            'fields' => ['array', 'list', 'max:10'],
            'fields.*.label' => ['nullable', 'string', 'max:70'],
            'fields.*.type' => ['required', 'in:text,number,date,checkbox,textarea'],
            'fields.*.required' => ['boolean'],
            'fields.*.public' => ['boolean'],
            'roles' => ['array', 'list', 'max:4'],
            'roles.*.name' => ['nullable', 'string', 'max:50'],
            'roles.*.permissions' => ['array'],
            'roles.*.permissions.*' => [Rule::enum(VendorPermission::class)],
            'width' => ['required', 'integer', 'between:50,120'],
            'height' => ['required', 'integer', 'between:25,120'],
        ]);
        $fields = [];
        foreach ($data['fields'] ?? [] as $index => $field) {
            if (blank($field['label'] ?? null)) {
                continue;
            }
            $fields[] = [
                'key' => 'field_'.$index,
                'label' => $field['label'],
                'type' => $field['type'],
                'is_required' => (bool) ($field['required'] ?? false),
                'is_public' => (bool) ($field['public'] ?? false),
            ];
        }
        $roles = [];
        foreach ($data['roles'] ?? [] as $role) {
            if (blank($role['name'] ?? null)) {
                continue;
            }
            $key = Str::lower($role['name']);
            if (isset($roles[$key])) {
                throw ValidationException::withMessages(['roles' => 'Each role needs a distinct name.']);
            }
            $roles[$key] = ['name' => $role['name'], 'permissions' => array_fill_keys($role['permissions'] ?? [], 'all')];
        }
        $industry->starter = [
            'name' => $data['name'], 'identifier' => $data['identifier'],
            'fields' => $fields, 'roles' => array_values($roles),
            'width' => (int) $data['width'], 'height' => (int) $data['height'],
        ];
        $industry->save();

        return to_route('admin.starters')->with('saved', $industry->name);
    }
}
