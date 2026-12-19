<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\StoreUserRequest;
use App\Http\Requests\Shared\UpdateUserRequest;
use App\Models\User;
use App\Support\DataTable\DataTable;
use App\Support\DataTable\HasDataTable;
use App\Support\Exports\Definitions\UsersExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UserController extends Controller
{
    use HasDataTable;

    public function index(Request $request)
    {
        GateHelper::read(FoundationEntity::Users);

        $actor = $request->user();

        return Inertia::render('shared/users/index', [
            'users' => Inertia::defer(fn (): array => $this->usersTable($actor)
                ->transform(fn (User $user): array => [
                    // Named fields, not `...$user->toArray()`: that shipped every
                    // listed user's numeric id, `erased_at`, `deleted_at` and —
                    // once permissions were eager-loaded for the impersonation
                    // check — their complete permission set, to anyone holding
                    // `read.users`. That is a map of the very hierarchy
                    // canImpersonateUser() enforces. The page uses six fields.
                    'uuid' => $user->uuid,
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->status,
                    'created_at' => $user->created_at,
                    'role' => $user->roles->first()?->name,
                    // Drives the per-row "Login as" action (see users/index.tsx).
                    'can_impersonate' => $actor->canImpersonateUser($user),
                ])
                ->toArray()),
        ]);
    }

    public function export(Request $request, UsersExport $definition): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        GateHelper::read(FoundationEntity::Users);

        return $this->exportResponse($request, $definition, $this->usersTable($request->user())->transform($definition->row(...)), 'users');
    }

    public function store(StoreUserRequest $request)
    {
        GateHelper::create(FoundationEntity::Users);

        $validated = $request->validated();

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => filled($validated['password'] ?? null) ? Hash::make($validated['password']) : null,
        ]);

        $user->assignRole($validated['role']);

        Toast::success('User created successfully.');

        return to_route($request->user()->panelRouteName('users.index'));
    }

    public function update(UpdateUserRequest $request, $uuid)
    {
        GateHelper::update(FoundationEntity::Users);

        $user = User::findByUuid($uuid);

        $validated = $request->validated();

        $user->name = $validated['name'];
        $user->email = $validated['email'];

        if ($request->filled('password')) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        $this->refreshActingUser($request, $user);

        $user->syncRoles([$validated['role']]);

        Toast::success('User updated successfully.');

        return to_route($request->user()->panelRouteName('users.index'));
    }

    public function destroy(Request $request, $uuid)
    {
        GateHelper::delete(FoundationEntity::Users);

        $user = User::findByUuid($uuid);

        // The gate above only says "may manage users at all". The policy is what
        // panel-locks the target and keeps main users / the super-admin out of
        // reach — without it any `delete.users` holder could remove any account.
        Gate::authorize('delete', $user);

        $user->delete();

        Toast::success('User deleted successfully.');

        return to_route($request->user()->panelRouteName('users.index'));
    }

    /**
     * Persist an inline table-cell edit (currently the status switch).
     */
    public function updateCell(Request $request, $uuid): JsonResponse
    {
        GateHelper::update(FoundationEntity::Users);

        $user = User::findByUuid($uuid);

        Gate::authorize('update', $user);

        $validator = Validator::make($request->all(), [
            'field' => ['required', 'string', 'in:status'],
            'value' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $field = $request->input('field');
        // @phpstan-ignore argument.type (the field is validated against the toggleable list above, PHPStan cannot see a dynamic key)
        $user->update([$field => $validator->validated()['value'] ? 1 : 0]);

        return response()->json([
            'value' => $user->{$field},
        ]);
    }

    private function usersTable(User $actor): DataTable
    {
        $definition = new UsersExport();

        return $this->dataTable(
            User::query()
                // `roles.permissions` and `permissions` because canImpersonateUser()
                // compares the actor's permission set against each row's; without
                // them that is two extra queries per impersonatable user.
                ->with(['roles.permissions', 'permissions'])
                ->visibleTo($actor)
        )
            ->allowedFilters($definition->filters())
            ->allowedSorts($definition->sorts())
            ->defaultSort($definition->defaultSort());
    }

    /**
     * Point the guard at the instance we just saved, when it is the acting user.
     *
     * A password written here bypasses the guard, so AuthenticateSession's
     * terminating stamp would record the guard's STALE instance — and the next
     * request would compare that against the new stored hash, fail, and sign the
     * admin out with no explanation. `UserPolicy::update()` permits self-edit
     * (unlike `delete()`), so this is reachable.
     */
    private function refreshActingUser(Request $request, User $user): void
    {
        if ($user->is($request->user())) {
            Auth::setUser($user);
        }
    }
}
