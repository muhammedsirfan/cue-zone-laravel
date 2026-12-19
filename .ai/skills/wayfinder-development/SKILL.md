---
name: wayfinder-development
description: "Calls Laravel routes and controller actions from the React frontend through the typed functions Laravel Wayfinder generates into resources/js/generated, and regenerates them after a route change. Covers imports from @/generated/actions and @/generated/routes, .url(), .get(), .post(), .form(), query params and route model binding. Use when frontend code links, submits or fetches to a backend route, when a route-related TypeScript error appears, or when routes changed and the generated functions are stale. Not for backend-only work."
license: MIT
metadata:
  author: laravel
  overrides: "Boost's wayfinder-development skill; this project generates into resources/js/generated"
  boost-sha256: "2ec4662d2a447676a29b3e011b03416bca3285daa916df0818bf1a5d5597def8"
---

# Wayfinder Development

This project overrides Boost's Wayfinder skill. Wayfinder writes to `resources/js/generated/`, not to its defaults (`resources/js/actions/`, `resources/js/routes/`). Nothing imports the defaults. Read `.ai/rules/js.md` before you regenerate.

## Documentation

Use `search-docs` for detailed Wayfinder patterns and documentation. Where the docs show `@/actions/` or `@/routes/`, this project uses `@/generated/actions/` and `@/generated/routes/`.

## Generate routes

The Vite plugin regenerates on `pnpm run build` and while the dev server runs. That is the normal path.

If you must use the CLI, always pass the path. A bare `php artisan wayfinder:generate` writes to the defaults, and `generated/` silently goes stale:

```bash
php artisan wayfinder:generate --path="resources/js/generated" --with-form --no-interaction
```

`--with-form` matches the plugin's `formVariants: true`. If a stray run created `resources/js/actions/`, `resources/js/routes/` or `resources/js/wayfinder/`, delete them; they are gitignored.

## Import patterns

```typescript
// Controller actions: named imports, for tree-shaking.
import { store } from "@/generated/actions/App/Http/Controllers/Auth/AuthenticatedSessionController";

// Named routes.
import { update as scheduleUpdate } from "@/generated/routes/backups/schedule";
import { dashboard } from "@/generated/routes";
```

## Common methods

```typescript
show(1); // { url: "/posts/1", method: "get" }
show.url(1); // "/posts/1"
show.get(1);
store.post();
update.patch(1);
destroy.delete(1);
store.form(); // { action: "/posts", method: "post" }
show(1, { query: { page: 1 } }); // "/posts/1?page=1"
```

## Wayfinder and Inertia

```typescript
<Form {...store.form()}><input name="title" /></Form>
```

Forms in this project use `XForm` (see `.ai/skills/project-conventions/`), which takes the route from these same functions.

## Verification

1. Regenerate with `pnpm run build`, or the CLI command above with `--path`.
2. Run `pnpm types`: every `@/generated/...` import must resolve.
3. Check that the route URLs match the expected paths.

## Common pitfalls

- Importing from `@/actions/` or `@/routes/`. Those paths do not exist here.
- Running `wayfinder:generate` without `--path="resources/js/generated"`.
- Using default imports instead of named imports, which breaks tree-shaking.
- Forgetting to regenerate after a route change.
- Not using type-safe parameter objects for route model binding.
