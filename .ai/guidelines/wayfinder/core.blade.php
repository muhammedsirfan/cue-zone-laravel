{{-- Overrides Boost's wayfinder/core.blade.php. boost-sha256: d54ae517f0f8c6a261a622b49824863f53b865761414260ec2c175295466665b --}}
@scoped(['resources/js/**'])
# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. This project generates into `resources/js/generated`, so import from `@/generated/actions/` (controllers) or `@/generated/routes/` (named routes). Where the `wayfinder-development` skill shows `@/actions/` or `@/routes/`, add `generated/`. See `.ai/rules/js.md` before running `wayfinder:generate`.
@endscoped
