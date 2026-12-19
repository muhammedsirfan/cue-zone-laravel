<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\SavedTableViewRequest;
use App\Models\SavedTableView;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SavedTableViewController extends Controller
{
    public function store(SavedTableViewRequest $request): RedirectResponse
    {
        $user = $request->user();

        $this->orRejectTakenName(fn () => SavedTableView::query()->create([
            'user_id' => $user->id,
            'panel' => $user->panel()->value,
            'table_key' => $request->validated('table_key'),
            'name' => $request->validated('name'),
            'state' => $request->validated('state'),
            'is_shared' => $request->boolean('is_shared'),
        ]));

        Toast::success('View saved.');

        return back();
    }

    public function update(SavedTableViewRequest $request, SavedTableView $savedTableView): RedirectResponse
    {
        Gate::authorize('update', $savedTableView);

        $this->orRejectTakenName(fn () => $savedTableView->update($request->safe()->only(['name', 'state', 'is_shared'])));

        Toast::success('View updated.');

        return back();
    }

    public function destroy(SavedTableView $savedTableView): RedirectResponse
    {
        Gate::authorize('delete', $savedTableView);

        $savedTableView->delete();

        Toast::success('View deleted.');

        return back();
    }

    /**
     * The request's unique rule runs before the insert, so two saves of one name
     * can both pass it; the index then rejects the second, and that is the same
     * answer the rule would have given.
     */
    private function orRejectTakenName(Closure $write): void
    {
        // Its own transaction (a savepoint inside an outer one), so a constraint
        // error rolls back only this write and the request can carry on.
        try {
            DB::transaction(function () use ($write): void {
                $write();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => trans('validation.unique', ['attribute' => 'name']),
            ]);
        }
    }
}
