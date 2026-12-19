<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Contracts\Role as RoleContract;
use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\StoreRoleRequest;
use App\Http\Requests\Shared\UpdateRoleRequest;
use App\Models\Role;
use App\Support\Entities;
use App\Support\Roles;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;

final class RoleController extends Controller
{
    public function index(Request $request)
    {
        GateHelper::read(FoundationEntity::Roles);

        $actor = $request->user();

        return Inertia::render('shared/roles/index', [
            // The index only renders a total; shipping every permission row to
            // display an integer is pure payload.
            'permissionsCount' => Permission::query()->count(),
            // Only the sub-roles the actor manages: their own panel, excluding
            // built-in (system) roles which are code-defined and not editable —
            // except, for the super-admin, those with an editable part, whatever
            // their panel (the super-admin has no other way to reach them).
            'roles' => Role::with('permissions')
                ->withCount('users')
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $subRoles) => $subRoles->notSystem()->forPanel($actor->panel()))
                    ->orWhereIn('name', $this->editableBuiltInRoleNames($request)))
                ->get()
                ->each(fn (Role $role) => $role->setAttribute('is_built_in', $role->isSystem())),
            'userPermissions' => $this->actorPermissions($request),
        ]);
    }

    public function create(Request $request)
    {
        GateHelper::create(FoundationEntity::Roles);

        return Inertia::render('shared/roles/add', [
            ...$this->permissionPayload($request),
            'userPermissions' => $this->actorPermissions($request),
        ]);
    }

    public function store(StoreRoleRequest $request)
    {
        GateHelper::create(FoundationEntity::Roles);

        $validated = $request->validated();

        try {
            $role = Role::create([
                'name' => $validated['name'],
                'guard_name' => 'web',
                // Sub-roles always live in the creator's panel and never delegate.
                'panel' => $request->user()->panel()?->value,
                'can_delegate' => false,
                // Default to one rank below the creator when not explicitly set.
                'level' => $validated['level'] ?? $this->maxAssignableLevel($request),
            ]);

            $role->syncPermissions(
                Permission::query()->whereIn('id', $validated['permissions'] ?? [])->get()
            );

            Toast::success('Role created successfully.');

            return to_route($request->user()->panelRouteName('roles.index'));
        } catch (Exception $e) {
            report($e);
            Toast::error('Failed to create role.');

            return back()->withInput();
        }
    }

    public function edit(Request $request, Role $role)
    {
        GateHelper::update(FoundationEntity::Roles);

        // `update.roles` is panel-blind, exactly as `read.roles` is on show()
        // above. Without this, a main user in one panel could open another
        // panel's role and read its entire permission set.
        Gate::authorize('update', $role);

        // Built-in roles are code-defined and never editable — even by the
        // super-admin (who otherwise bypasses gates via Gate::before) — except
        // for the editable part a built-in role declares, which only the
        // super-admin may change.
        $editable = $role->editablePart();

        abort_if($role->isSystem() && ($editable === null || ! $request->user()->isSuperAdmin()), 403);

        // The matrix of a built-in role shows its fixed part (locked) beside the
        // editable part, even where the fixed part is not delegatable.
        $shown = $editable === null ? null : [...$editable, ...Roles::from($role->name)->permissions() ?? []];

        return Inertia::render('shared/roles/edit', [
            'role' => $role->load('permissions'),
            ...$this->permissionPayload($request, $shown),
            'builtIn' => $editable !== null,
            'lockedPermissionIds' => $editable === null ? [] : $this->fixedPermissionIds($role),
            'userPermissions' => $shown ?? $this->actorPermissions($request),
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role)
    {
        GateHelper::update(FoundationEntity::Roles);

        $editable = $role->editablePart();

        abort_if($role->isSystem() && ($editable === null || ! $request->user()->isSuperAdmin()), 403);

        $validated = $request->validated();

        if ($editable !== null) {
            return $this->updateEditablePart($request, $role, $validated, $editable);
        }

        try {
            // Panel and delegation are fixed on the sub-role; only the name,
            // impersonation level, and (de-escalated) permission set change.
            $role->update([
                'name' => $validated['name'],
                'level' => $validated['level'] ?? $role->level,
            ]);

            $role->syncPermissions(
                Permission::query()->whereIn('id', $validated['permissions'] ?? [])->get()
            );

            Toast::success('Role updated successfully.');

            return to_route($request->user()->panelRouteName('roles.index'));
        } catch (Exception $e) {
            report($e);
            Toast::error('Failed to update role.');

            return back()->withInput();
        }
    }

    public function search(Request $request)
    {
        GateHelper::read(FoundationEntity::Roles);

        $query = $request->input('q', '');
        $actor = $request->user();

        // Built-in roles are never assignable via the dashboard (code-only), so
        // only dynamic sub-roles within the actor's own panel are offered.
        $roles = Role::query()->when($query, fn ($q) => $q->where('name', 'like', '%'.$query.'%'))
            ->notSystem()
            ->forPanel($actor->panel())
            ->select('id', 'name')
            ->limit(10)
            ->get();

        return response()->json($roles);
    }

    public function destroy(Request $request, Role $role)
    {
        GateHelper::delete(FoundationEntity::Roles);
        abort_if($role->isSystem(), 403);

        // Route binding resolves by uuid across every panel; the policy is what
        // stops a delegator deleting another panel's sub-role.
        Gate::authorize('delete', $role);

        try {
            if ($role->users()->count() > 0) {
                Toast::warning('Cannot delete a role that is assigned to users.');

                return back()->withErrors(['error' => 'Cannot delete role that is assigned to users.']);
            }

            $role->syncPermissions([]);

            $role->delete();

            Toast::success('Role deleted successfully.');

            return to_route($request->user()->panelRouteName('roles.index'));
        } catch (Exception $e) {
            report($e);
            Toast::error('Failed to delete role.');

            return back();
        }
    }

    /**
     * Save the editable part of a built-in role. Its name and level are fixed in
     * code, so a submitted `name` or `level` is ignored; the fixed part is
     * always kept, and a submitted permission outside the two parts is dropped.
     *
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $editable
     */
    private function updateEditablePart(Request $request, Role $role, array $validated, array $editable): RedirectResponse
    {
        try {
            $submitted = Permission::query()->whereIn('id', $validated['permissions'] ?? [])->pluck('name')->all();

            $role->syncPermissions(array_values(array_unique([
                ...(Roles::from($role->name)->permissions() ?? []),
                ...array_intersect($submitted, $editable),
            ])));

            Toast::success('Role updated successfully.');

            return to_route($request->user()->panelRouteName('roles.index'));
        } catch (Exception $e) {
            report($e);
            Toast::error('Failed to update role.');

            return back()->withInput();
        }
    }

    /**
     * The permissions the actor may grant, grouped for the role form's matrix.
     * The client only renders what is sent, so the whole catalog is never
     * disclosed — management permissions the actor cannot offer stay out.
     *
     * @param  list<string>|null  $only  these names only, whatever the actor may grant (a built-in role's fixed and editable parts, super-admin only)
     * @return array{permissionGroups: list<array<string, mixed>>, permissionActions: list<array<string, string>>}
     */
    private function permissionPayload(Request $request, ?array $only = null): array
    {
        $rows = Permission::query()
            ->when(
                $only === null,
                static fn ($query) => $query->whereIn('id', $request->user()->assignablePermissionIds()),
                static fn ($query) => $query->whereIn('name', $only),
            )
            ->get()
            ->keyBy('name');

        $usedActions = [];
        $groups = [];

        foreach (Entities::groups() as $groupLabel) {
            $entities = [];

            foreach (Entities::all() as $entity) {
                if ($entity->group() !== $groupLabel) {
                    continue;
                }

                $actions = [];

                foreach (ActionEnum::COLUMN_ORDER as $action) {
                    $row = in_array($action, $entity->actions(), true)
                        ? $rows->get($entity->key($action))
                        : null;

                    if ($row === null) {
                        continue;
                    }

                    $usedActions[$action->value] = true;
                    $actions[] = ['action' => $action->value, 'name' => $row->name, 'id' => $row->id];
                }

                if ($actions === []) {
                    continue;
                }

                $entities[] = [
                    'key' => $entity->value,
                    'label' => $entity->label(),
                    'description' => $entity->description(),
                    'actions' => $actions,
                ];
            }

            if ($entities !== []) {
                $groups[] = ['label' => $groupLabel, 'entities' => $entities];
            }
        }

        return [
            'permissionGroups' => $groups,
            'permissionActions' => array_values(array_map(
                static fn (ActionEnum $action): array => [
                    'action' => $action->value,
                    'label' => $action->label(),
                    'description' => $action->description(),
                    'kind' => $action->kind(),
                ],
                array_filter(ActionEnum::COLUMN_ORDER, static fn (ActionEnum $action): bool => isset($usedActions[$action->value])),
            )),
        ];
    }

    /**
     * The permission names the actor may grant to a sub-role — held (or all, for
     * the super-admin) AND delegatable. The role form's matrix is bounded to
     * these, so management permissions never appear.
     *
     * @return list<string>
     */
    private function actorPermissions(Request $request): array
    {
        return Permission::query()->whereIn('id', $request->user()->assignablePermissionIds())
            ->pluck('name')
            ->all();
    }

    /**
     * The ids of a built-in role's fixed permissions that the matrix can show.
     *
     * @return list<int>
     */
    private function fixedPermissionIds(Role $role): array
    {
        return Permission::query()
            ->whereIn('name', Roles::from($role->name)->permissions() ?? [])
            ->pluck('id')
            ->all();
    }

    /**
     * Built-in roles with an editable part, which the super-admin manages in
     * the Roles UI alongside sub-roles. Nobody else sees them listed.
     *
     * @return list<string>
     */
    private function editableBuiltInRoleNames(Request $request): array
    {
        if (! $request->user()->isSuperAdmin()) {
            return [];
        }

        return array_values(array_map(
            static fn (RoleContract $builtIn): string => $builtIn->value,
            array_filter(Roles::all(), static fn (RoleContract $builtIn): bool => Roles::editablePart($builtIn) !== null),
        ));
    }

    /**
     * The impersonation level given to a new sub-role — one rank below the
     * actor's own, so a sub-role can never match or outrank its creator. The
     * roles form does not expose this; it is derived on create and preserved on
     * update (a `level` may still be posted directly, capped by RoleRequest).
     */
    private function maxAssignableLevel(Request $request): int
    {
        return max(1, $request->user()->roleLevel() - 1);
    }
}
