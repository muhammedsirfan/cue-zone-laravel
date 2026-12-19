<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ActionEnum;
use App\Support\Entities;
use App\Support\Panels;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Description('Export all permissions to a TypeScript file')]
#[Signature('export:permissions')]
final class ExportPermissionsEnum extends Command
{
    public function handle(): void
    {
        $actions = array_map(static fn (ActionEnum $action): string => $action->value, ActionEnum::cases());
        // Foundation entities first, then the project's — the file is sorted by
        // the formatter anyway, so the order here is not load-bearing.
        $entities = Entities::values();

        $ts = "export const Action = {\n";
        foreach ($actions as $action) {
            $ts .= '  '.Str::studly($action).": \"$action\",\n";
        }
        $ts .= "} as const;\n\n";

        $ts .= "export const Entity = {\n";
        foreach ($entities as $entity) {
            $ts .= '  '.Str::studly($entity).": \"$entity\",\n";
        }
        $ts .= "} as const;\n\n";

        $ts .= "export const Panel = {\n";
        foreach (Panels::values() as $panel) {
            $ts .= '  '.Str::studly($panel).": \"$panel\",\n";
        }
        $ts .= "} as const;\n\n";

        $ts .= "export type Action = (typeof Action)[keyof typeof Action];\n";
        $ts .= "export type Entity = (typeof Entity)[keyof typeof Entity];\n";
        $ts .= "export type Panel = (typeof Panel)[keyof typeof Panel];\n";

        $path = resource_path('js/lib/permissions.ts');
        file_put_contents($path, $ts);

        $this->info("Actions, Entities & Panels exported to: $path");
    }
}
