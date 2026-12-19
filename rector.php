<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Identical\FlipTypeControlToUseExclusiveTypeRector;
use Rector\Config\RectorConfig;
use Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector;
use RectorLaravel\Rector\Class_\TimeoutPropertyToTimeoutAttributeRector;
use RectorLaravel\Rector\Class_\TriesPropertyToTriesAttributeRector;
use RectorLaravel\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector;
use RectorLaravel\Rector\FuncCall\RemoveDumpDataDeadCodeRector;
use RectorLaravel\Rector\MethodCall\ContainerBindConcreteWithClosureOnlyRector;
use RectorLaravel\Rector\PropertyFetch\ReplaceFakerInstanceWithHelperRector;
use RectorLaravel\Rector\StaticCall\CarbonToDateFacadeRector;
use RectorLaravel\Rector\StaticCall\DispatchToHelperFunctionsRector;
use RectorLaravel\Set\LaravelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/public/index.php',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withCache(__DIR__.'/storage/framework/cache/rector')
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
    )
    ->withPhpSets()
    // Picks the upgrade rules for the Laravel version actually installed. The
    // LaravelSetList::LARAVEL_* version constants are all deprecated in favour
    // of this, so pinning one would pin us to a Laravel we are not on.
    ->withComposerBased(laravel: true)
    ->withSets([
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
        LaravelSetList::LARAVEL_IF_HELPERS,
        LaravelSetList::LARAVEL_TYPE_DECLARATIONS,
        // `User::where(...)` => `User::query()->where(...)`. The codebase already
        // prefers the explicit builder; this stops the two styles drifting.
        LaravelSetList::LARAVEL_ELOQUENT_MAGIC_METHOD_TO_QUERY_BUILDER,
    ])
    // Deliberately NOT LARAVEL_STATIC_TO_INJECTION: it rewrites facades into
    // constructor injection, which is not how this codebase is written.
    ->withSkip([
        // Pest files are closures at file scope; privatization tries to reshape
        // them into class members and produces nonsense.
        __DIR__.'/tests/Pest.php',
        __DIR__.'/tests/Project/helpers.php',

        // WRONG, not merely noisy. It read the second argument of
        // `PushMessage::fromCampaign($campaign, $channel)` as surplus and deleted
        // it, quietly changing what the test asserts.
        RemoveExtraParametersRector::class,

        // Rewrites `app()->bind(Contract::class, $closure)` to
        // `app()->bind($closure)`, dropping the abstract. The binding no longer
        // resolves anything.
        ContainerBindConcreteWithClosureOnlyRector::class,

        // `app()` => `resolve()` across 53 files. The two are the same function;
        // this codebase says `app()` everywhere and a lateral rename is churn.
        RectorLaravel\Rector\FuncCall\AppToResolveRector::class,

        // `Job::dispatch($x)` => `dispatch(new Job($x))`. Longer, and the static
        // form is the one Laravel's own docs lead with.
        DispatchToHelperFunctionsRector::class,

        // `$x !== null` => `$x instanceof Some\Long\Interface`. Narrower than the
        // null check it replaces, and harder to read.
        FlipTypeControlToUseExclusiveTypeRector::class,

        // Makes trait scopes protected without renaming them, leaving half of a
        // migration the attribute rule does properly.
        MakeModelAttributesAndScopesProtectedRector::class,

        // `throw_if`/`abort_if` read well, but PHPStan cannot narrow a type
        // through them the way it can through `if (...) { throw ... }`. Static
        // analysis is worth more here than the saved line.
        RectorLaravel\Rector\If_\ThrowIfRector::class,
        RectorLaravel\Rector\If_\AbortIfRector::class,

        // Deliberate $_ENV manipulation: these tests re-boot the application to
        // prove a config flag takes effect, which `env()` cannot express.
        RectorLaravel\Rector\ArrayDimFetch\EnvVariableToEnvHelperRector::class,

        // Moves `$tries` / `$timeout` into attributes, but both are READ as
        // properties at runtime — `$this->attempts() < $this->tries` in
        // SendNotificationCampaignJob, and `$job->tries = 1` in a test. An
        // attribute is not a property, so the read becomes undefined.
        TimeoutPropertyToTimeoutAttributeRector::class,
        TriesPropertyToTriesAttributeRector::class,

        // `Carbon::` => `Date::`, which resolves to CarbonImmutable here because
        // nunomaduro/essentials turns ImmutableDates on. Every `?Carbon` return
        // type in the audience filters then fails at runtime.
        CarbonToDateFacadeRector::class,

        ReplaceFakerInstanceWithHelperRector::class,
        RemoveDumpDataDeadCodeRector::class,
    ]);
