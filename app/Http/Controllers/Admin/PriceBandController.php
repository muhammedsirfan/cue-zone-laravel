<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PriceBandController
{
    public function index(): View
    {
        return view('price-bands', ['plans' => Plan::query()->orderBy('name')->get()]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate([
            'included_minutes' => ['required', 'integer', 'between:0,1000000'],
            'included_chats' => ['required', 'integer', 'between:0,1000000'],
            'minute_cost' => ['required', 'integer', 'between:0,100000'],
            'chat_cost' => ['required', 'integer', 'between:0,100000'],
            'bands' => ['required', 'array', 'max:10'],
            'bands.*' => ['array:through,price'],
            'bands.*.through' => ['required_with:bands.*.price', 'nullable', 'integer', 'min:1'],
            'bands.*.price' => ['required_with:bands.*.through', 'nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
        ]);
        DB::transaction(function () use ($data, $plan): void {
            $locked = Plan::query()->lockForUpdate()->findOrFail($plan->id);
            $bands = [];
            $previous = 0;
            foreach ($data['bands'] as $row) {
                if (blank($row['through'] ?? null) && blank($row['price'] ?? null)) {
                    continue;
                }
                $through = (int) ($row['through'] ?? 0);
                if ($through <= $previous || $through > $locked->max_users || ! isset($row['price'])) {
                    throw ValidationException::withMessages(['bands' => 'Enter increasing upper limits within the plan maximum and a price for each.']);
                }
                $bands[] = ['through' => $through, 'price' => (string) $row['price']];
                $previous = $through;
            }
            if ($bands && $previous !== (int) $locked->max_users) {
                throw ValidationException::withMessages(['bands' => 'The final band must reach the plan maximum.']);
            }
            foreach (['included_minutes', 'included_chats', 'minute_cost', 'chat_cost'] as $field) {
                $locked->{$field} = (int) $data[$field];
            }
            $locked->staff_bands = $bands ?: null;
            $locked->save();
        });

        return to_route('admin.bands')->with('saved', $plan->name);
    }
}
