# Project Rules Index

Before planning or editing, find the row whose globs match the file's path and read that rule file.

| Applies to | Rule file |
| --- | --- |
| routes/api.php, routes/foundation/api.php, routes/foundation/mobile.php, routes/foundation/shared.php, app/Http/Controllers/Api/**, app/Http/Resources/**, app/Http/Middleware/{AssignRequestId,SetApiLocale,EnsureCustomer,EnsureNotCustomer,Idempotent}.php, app/Support/Api/**, routes/demo/mobile.php, app/Http/Controllers/Demo/Mobile/**, app/Providers/MobileApiServiceProvider.php, config/mobile.php, config/project/mobile.php | .ai/rules/api.md |
| resources/js/{config/nav.ts,lib/foundation-nav.ts,hooks/use-nav-items.ts} | .ai/rules/config.md |
| app/Http/Controllers/** | .ai/rules/controllers.md |
| database/** | .ai/rules/database.md |
| docs/**, **/*.md | .ai/rules/docs.md |
| resources/js/components/vendor/editor/** | .ai/rules/editor.md |
| resources/js/components/x/form/__tests__/** | .ai/rules/form-tests.md |
| resources/js/components/x/form/**, resources/js/components/x/components/** | .ai/rules/form.md |
| **/*.{php,ts,tsx} | .ai/rules/general.md |
| resources/js/** | .ai/rules/js.md |
| database/migrations/** | .ai/rules/migrations.md |
| app/Models/** | .ai/rules/models.md |
| {config/privacy.php,app/Support/Privacy/**,app/Console/Commands/{PrivacyCheck,EraseUser,EraseCustomer,ExportUser,PruneDataExports,PruneNotifications,PurgeStaleUsers}.php,tests/Feature/Privacy/**}, app/Contracts/{ErasesPersonalData,ExportsPersonalData,PersonalDataSubject,PurgesExternalState,RefusesErasure}.php, app/Enums/ErasureTier.php, app/Traits/HasPersonalData.php, app/Policies/StoredUploadPolicy.php, resources/js/pages/settings/privacy.tsx | .ai/rules/privacy.md |
| resources/js/components/shadcn/**, resources/js/components/vendor/**, resources/js/components/ui/** | .ai/rules/shadcn.md |
| tests/** | .ai/rules/tests.md |
| app/Helpers/FileHelper.php, app/Support/Uploads/**, app/Http/Controllers/Api/UploadController.php, app/Http/Controllers/FileController.php, app/Console/Commands/PruneTemporaryFiles.php, config/uploads.php, app/Rules/OwnedUpload.php, app/Rules/OwnedApiUpload.php, app/Http/Controllers/Api/V1/Customer/UploadController.php, app/Console/Commands/PruneApiUploads.php | .ai/rules/uploads.md |
