# Panels, Built-in Roles & Delegation

How authorization is structured across the app. Read this before adding a route, a role, a user-facing persona, or any roles/users management. The template ships two panels — **admin** and **staff** — as canonical, worked examples of the pattern; a real project adds as many personas as it needs (customer, vendor, manager, delivery, …). Treat every `Staff`/`Products` reference below as _"one example of the general shape"_, not a fixed part of the framework.

## The three concepts

- **Panel** (`FoundationPanel` ships admin; add your own to `app/Enums/ProjectPanel.php`) — an application _surface_: its own URL prefix, dashboard, nav, and routes. Cases: `Admin` (`/admin/*`), `Staff` (`/staff/*`). A user belongs to exactly one panel, derived from their single role. `Panels::home()` → the post-login route (`admin.dashboard` / `staff.dashboard`); `Panels::route('roles.index')` → `admin.roles.index` etc.
- **Built-in role** (`FoundationRole` ships the super-admin; add your own to `app/Enums/ProjectRole.php`) — a _code-defined_ role. Its panel, delegation flag, and permission set are **static** and set only in code — never editable through the dashboard. `Admin` is additionally the **super-admin**, short-circuited by `Gate::before` in `FoundationServiceProvider` (implicitly holds every permission). Each case declares `panel()`, `canDelegate()`, and `permissions()` (`null` = all). `Roles::values()` lists them for exclusion queries.
- **Sub-role** — a role _created dynamically_ through the Roles UI by a panel's main user. Always lives in the creator's panel, is never delegatable, and may only hold a **subset of the creator's own delegatable permissions** (de-escalation). Everything the UI creates is a sub-role; built-in roles are seeded.

A **main user** holds a built-in role (`User::isMainUser()`). A **sub-user** holds a sub-role. Only main users see/use the roles & users management surface — sub-users only carry out their granted task permissions.

A role's `can_delegate` flag and its permission set must agree: a role granted `*.roles` / `*.users` and mounted behind the management routes must also return `true` from `Roles::canDelegate()`, or its holders can open the management UI while every write 403s in the policies.

## Seeding — `PermissionsSeeder`

Loops `Roles::cases()` and, for each, syncs the code-defined `permissions()` (or all, for admin), sets `panel` + `can_delegate`, and marks it built-in. Then assigns `admin` to the env default user. Adding a built-in role = add a `FoundationRole` / `ProjectRole` case + re-seed; there is no UI path.

## Entity metadata — for the permission form

Every entity must declare three labels and descriptions for the admin choosing permissions. Each one is a `match` over **all** cases, so a new case cannot be added without filling them in (`app/Enums/ProjectEntity.php`):

```php
case Products = 'products';
case StaffUsers = 'staff-users';

public function label(): string
{
    return match ($this) {
        self::Products => 'Products',
        self::StaffUsers => 'Staff users',
    };
}

public function group(): string
{
    return match ($this) {
        self::Products => 'Demo',
        self::StaffUsers => 'Access control',
    };
}

public function description(): string
{
    return match ($this) {
        self::Products => 'Manage the demo product catalogue.',
        self::StaffUsers => 'Manage staff accounts.',
    };
}
```

- `label()` — the entity name on the role form (e.g. "Products", "Users").
- `group()` — the section on the role form (e.g. "General", "Access control", "Engagement", "System"). New groups follow the foundation's four in `Entities::GROUP_ORDER`.
- `description()` — one sentence for an admin choosing permissions, explaining what the entity's actions allow (e.g. "Create, read, update and delete products.").

## Action metadata — `ActionEnum::kind()`

`ActionEnum` routes actions into two groups on the permission form via `kind()`:
- `kind() === "Records"` — Create, Read, Update, Delete (the common CRUD actions).
- `kind() === "Special"` — Access (reach a section), Manage (full control), Impersonate (sign in as).

## Editable built-in roles — `HasEditablePermissions`

A built-in role may also implement `App\Contracts\HasEditablePermissions` to declare a part the super-admin edits in the Roles UI; `permissions()` stays the fixed part. The three methods are `editablePermissions()`, `defaultEditablePermissions()` (what a newly created role starts with) and `grantsNewEditablePermissions()` (whether a permission created by a seed run is granted automatically).

- **Editable part:** `Roles::editablePart($role)` = `editablePermissions()` ∩ `PermissionEnum::delegatable()`. It is `null` — the role stays locked — when the role has no such part or its `permissions()` is `null` (the super-admin).
- **Who edits:** only the super-admin. Anyone else gets 403 (the policy still denies `isSystem()` roles); a role with no editable part gets 403 even for the super-admin. The role's name, level and panel are fixed in code: a submitted value is ignored.
- **What is accepted:** a submitted permission outside the fixed and editable parts is silently dropped (the seeder does the same). The fixed part is always re-applied on save, and delegatable permissions are the only ones the part can contain, so the super-admin cannot grant a management permission this way.
- **Seeding:** `PermissionsSeeder` re-syncs the fixed part and keeps the stored editable selection. The role starts with `defaultEditablePermissions()` only when that run creates its row. An existing role keeps what it holds within the fixed and editable parts: a role that newly adopts the contract keeps the permissions it already holds (those that move from `permissions()` to `editablePermissions()` stay), and an editable part the super-admin cleared stays cleared. A permission created by that seed run is added only to a role that already existed and whose `grantsNewEditablePermissions()` is true; on a fresh install every permission is new, and a new role still gets only its defaults.
- **Sub-roles:** removing a permission from the editable part does not remove it from sub-roles that holders already created.
- **Audit:** the permission sync fires the Spatie events, so `LogPrivilegeChange` records `permissions.granted` / `permissions.revoked`.
- **UI:** the edit matrix shows the fixed part checked and disabled (`lockedPermissionIds`) beside the toggleable editable part; the index lists such roles of every panel (the super-admin sits in the admin panel and could not reach another panel's role otherwise), with a built-in badge, the panel name and no delete button, for the super-admin only.
- **Tests:** no role shipped with the foundation has an editable part, so tests register fixtures (`tests/Fixtures/EditableRoleFixture.php`) with `Roles::fake()` and reset them with `Roles::flushFakes()`.

## Authorization layers (all enforced together)

1. **`Gate::before`** — the super-admin (`admin` role) bypasses every gate. Returns `null` for everyone else so normal checks proceed.
2. **`GateHelper::{read,create,update,delete}(FoundationEntity::X)`** — the per-action permission-string check in every controller action (unchanged; see `backend-crud.md`).
3. **`panel:{name}` middleware** (`EnsurePanelAccess`) — isolates a route group to one panel. The super-admin passes any panel; everyone else must match. This is the hard boundary between panels.
4. **`main` middleware** (`EnsureMainUser`) — restricts a route group to main users. All roles/users management routes sit behind it, so sub-users can never reach them.
5. **`RolePolicy` / `UserPolicy`** — delegation rules: the actor must `canDelegate()`, may only touch their own panel (`sharesPanel`), and may not edit built-in (`isSystem()`) roles. `UserPolicy` also keeps main users and the super-admin out of reach entirely. The super-admin bypasses policies via `Gate::before`, so the built-in-role edit block is _also_ enforced with an explicit `abort_if($role->isSystem(), 403)` in `RoleController::edit/update/destroy`.

   **`GateHelper` is not enough on its own.** The permission string is panel-blind by construction — it answers "may this user touch roles/users at all", not "may they touch _this_ one". Every action that resolves a specific record (`show`, `destroy`, `updateCell`, and anything binding `{user}`/`{role}` by uuid) MUST also call `Gate::authorize('view'|'update'|'delete', $model)`. Form requests give `store` and `update` this for free via their `authorize()`; the others have no form request and must do it themselves.

6. **Form requests** (`RoleRequest`, `UserRequest`) — enforce de-escalation in validation: granted permissions must be in `User::assignablePermissionIds()`; an assigned role must be a non-built-in role in a panel the actor may target.

## Delegatable vs. management permissions

`FoundationEntity::isDelegatable()` marks which permissions a main user may grant to a sub-role — **only task entities** (in this template, the example `Products` module plus `Dashboard`; your own feature entities go here too). Management/system entities (`Roles`, `Users`, the persona-user entities like `StaffUsers`, `Backups`, `System`) are never delegatable: only built-in roles hold them. The exact grantable set is `PermissionEnum::delegatable()` = _all actions of delegatable entities_ **plus the single carve-out `impersonate.users`** (a `Users` action that IS delegatable even though the `Users` entity is management-only). `User::assignablePermissionIds()` = _held ∩ `PermissionEnum::delegatable()`_, so those permissions (and only those) appear in the sub-role permission matrix even for a main user who holds more.

## Impersonation ("login as") — `lab404/laravel-impersonate`

A user may impersonate another via a role-**level** hierarchy. Each role carries an integer `level` (`roles.level`; built-in levels come from `Roles::level()` — Admin 100, Staff 50; sub-roles get a level below their creator, editable on the roles form and validated `1..actorLevel-1`). Rules live in `User::canImpersonateUser($target)`: never self / not already impersonating, target must be impersonatable (`canBeImpersonated()` = active AND not the super-admin), and — unless the actor is the super-admin (who may impersonate any impersonatable user) — the actor must hold `impersonate.users` (`canImpersonate()`), share the target's panel, and outrank them (`roleLevel()` strictly greater).

- **Permission** — `ActionEnum::Impersonate` → `impersonate.users`, added to `FoundationEntity::Users->actions()`. Staff's built-in role holds it; it's delegatable (via the `PermissionEnum::delegatable()` carve-out) so a main user can grant it to sub-roles from the normal permission matrix (add `impersonate` to the frontend matrix's `ACTION_ORDER`/`ACTION_LABELS`).
- **Routes** — unprefixed and shared in the `auth` group (like logout): `impersonate.start` ({user} by uuid, authorized by `ImpersonateController` via `canImpersonateUser`, `throttle:impersonate` + `password.confirm`) and `impersonate.leave` (open to any authenticated user, with **no** step-up, so an impersonated and possibly low-privilege session can always exit). Both actions regenerate the session, because lab404's `quietLogin`/`quietLogout` swap the user without `session()->migrate()`.
- **Blocked while impersonating** — `settings/profile` and `settings/password` carry `impersonate.protect`, so an impersonator cannot take over the account they are standing in for.
- **Frontend** — the Users table exposes a per-row "Login as" action gated by a server-computed `can_impersonate` flag (`$actor->canImpersonateUser($user)` in the controller transform) via the action `show` predicate. `HandleInertiaRequests` shares an `impersonate` prop ({active, impersonator, user}) that drives `ImpersonationBanner` (rendered in `app-sidebar-layout`) with an Exit button posting to `impersonate.leave`.

## `User` helpers

`panel()`, `homeRoute()`, `isSuperAdmin()`, `isMainUser()`, `canDelegate()`, `panelRouteName('roles.index')` (→ panel-prefixed route name for redirects), `assignablePermissionIds()` (de-escalation ∩ delegatable), `targetablePanels()`, `roleLevel()`, `canImpersonateUser($target)`.

`loginMethod()` is the panel's sign-in method (`LoginMethod`; see `auth-and-settings.md`), `canResetPasswordByEmail()` follows it.

`homeRoute()` returns the panel dashboard only if the user holds `access.dashboard` (both dashboard controllers enforce it); otherwise it falls back to `profile.edit`, so a sub-user without it is never redirected into a 403 after login.

## Routes — one group per panel

- **Admin** — `routes/panels/admin.php`, `Route::prefix('admin')->name('admin.') ->middleware(['auth','panel:admin'])`. Feature/resource routes sit directly in it; roles/users and each persona-user module go inside a nested `->middleware('main')` group.
- **Staff** — `routes/panels/staff.php`, `Route::prefix('staff')->name('staff.') ->middleware(['auth','panel:staff'])`, with the same nested `main` group for staff roles/users.
- **Shared** — logout, uploads, settings (profile/password/appearance) stay **unprefixed** in `routes/foundation/shared.php` (every panel uses them). Backups is admin-only via `->middleware('can:read.backups')`.

Panels are symmetric on the frontend too: `resources/js/pages/<panel>/` for panel-owned pages (`admin/`, `staff/`) and `resources/js/pages/shared/` for pages mounted under several panels. Controllers mirror it exactly — `app/Http/Controllers/{Admin,Staff,Shared}/`.

`RoleController`/`UserController` are **shared** across panels (mounted under both prefixes). They panel- scope their queries and redirect with `route($request->user()->panelRouteName('roles.index'))`, so the same controller serves `admin.roles.*` and `staff.roles.*`. The roles index/search exclude built-in roles (`->notSystem()`) and scope to the actor's panel (`->forPanel(...)`).

## Persona users — creation & onboarding

A persona's users can be created through **whatever flow the project needs** — an admin-managed CRUD module, public self-registration, an invite link, an external sync/webhook, a console command, etc. Whatever the path, the one requirement is: **assign the persona's built-in `FoundationRole` / `ProjectRole` case** so the panel, home route, and permission wiring apply (a user's panel derives from its single role).

- **Admin-managed (example flow)** — the template ships `StaffUserController` (admin panel): a normal CRUD that **auto-assigns its persona's built-in role on create** (here `Roles::Staff`, no role picker) and 404s any uuid outside that role. Its permissions come from a dedicated persona entity (here `FoundationEntity::StaffUsers`). Mirror this per persona that admins manage (`<Persona>UserController` + `FoundationEntity::<Persona>Users`).
- **Self-registration / invite / other** — register the user however the flow dictates, then assign the persona's `FoundationRole` / `ProjectRole` case; `FoundationPanel` / `ProjectPanel` + `User::homeRoute()` route them into their panel automatically. No admin module is required for personas that onboard themselves.

Main users (any built-in-role holder) are **hidden from the generic Users table** — the Users index filters `whereDoesntHave('roles', Roles::values())` — since they're managed through their persona module/flow, not the shared Users CRUD.

## Frontend

- `HandleInertiaRequests` shares `auth.panel`. `Configs.navByPanel` (`config.ts`) is a per-panel nav registry; `AppSidebar` picks the current panel's list and filters by permission (so management items hide for sub-users automatically).
- **Shared management pages** (`pages/shared/roles/*`, `pages/shared/users/index.tsx`) use the `usePanelRoutes()` hook (`@/hooks/use-panel-routes`) to pick the correctly prefixed Wayfinder module (`admin.*` vs `staff.*`) from `auth.panel` — so one page component serves both panels. Panel-specific pages import their own module directly (e.g. `@/generated/routes/admin/<resource>`).
- Login / `/` / `RedirectIfAuthenticated` send users to `User::homeRoute()` (their panel dashboard); the sidebar logo links to `/` (which redirects per panel).

## Adding a new persona (e.g. manager, delivery)

1. Add a `FoundationPanel` / `ProjectPanel` case + a `FoundationRole` / `ProjectRole` case (with its `panel()`, `canDelegate()`, static `permissions()`); re-seed.
2. Add a route group mirroring `staff.php` (own dashboard + feature routes + a `main` group for roles/users if the persona delegates).
3. Add `navByPanel.<panel>` in `config.ts` and extend `usePanelRoutes()` if the persona has roles/users management.
4. Choose how that persona's users are onboarded (see _Persona users — creation & onboarding_): for an admin-managed persona, add a dedicated `<Persona>UserController` + `FoundationEntity::<Persona>Users` (mirroring the staff-users example); for self-registration/invite/other, wire that flow to assign the persona's `FoundationRole` / `ProjectRole` case instead — no dedicated module needed.
5. Regenerate: `php artisan export:permissions` and Wayfinder (see `backend-crud.md` / SKILL Wayfinder note).
