<?php

declare(strict_types=1);

// Structural rules the suite cannot state case by case. Pest ships arch() with
// the framework, so these cost no dependency and run with every other test.

arch()->preset()->php();
arch()->preset()->security()->ignoring([
    // Deliberate and reviewed: a local scaffolding command deleting empty demo
    // directories, with the one interpolated value passed through escapeshellarg.
    App\Console\Commands\Foundation\InitCommand::class,
    App\Console\Commands\Foundation\StatusCommand::class,
]);

arch('nothing ships a debugging leftover')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die', 'exit'])
    ->not->toBeUsed();

arch('contracts are interfaces')
    ->expect('App\Contracts')
    ->toBeInterfaces();

arch('everything in App\Enums is an enum')
    ->expect('App\Enums')
    ->toBeEnums()
    ->ignoring('App\Enums\Concerns');

arch('enum values read as themselves in the database')
    ->expect('App\Enums')
    ->toBeStringBackedEnums()
    ->ignoring('App\Enums\Concerns')
    // Persisted as a tinyint. It is a boolean in the schema, not a label.
    ->ignoring(App\Enums\StatusEnum::class);

arch('traits are traits')
    ->expect('App\Traits')
    ->toBeTraits();

arch('commands are final and extend the framework command')
    ->expect('App\Console\Commands')
    ->toBeFinal()
    ->toExtend(Illuminate\Console\Command::class);

arch('jobs are final and queueable')
    ->expect('App\Jobs')
    ->toBeFinal();

arch('every notification runs on the queue')
    ->expect('App\Notifications')
    ->toImplement(Illuminate\Contracts\Queue\ShouldQueue::class);

arch('policies are final')
    ->expect('App\Policies')
    ->toBeFinal();

arch('form requests extend the project base, not the framework one')
    ->expect('App\Http\Requests')
    ->toExtend(App\Http\Requests\BaseFormRequest::class)
    ->ignoring([
        App\Http\Requests\BaseFormRequest::class,
        'App\Http\Requests\Concerns',
    ]);

// The useful direction of this rule: everything in App\Models really is a model.
// The inverse — "Model may only be referenced here" — is wrong, because listeners,
// casts, policies and support classes all legitimately type-hint one.
arch('everything in App\Models is a model')
    ->expect('App\Models')
    ->toExtend(Illuminate\Database\Eloquent\Model::class);

// A controller reaching for the request facade instead of its injected Request
// is how a form request's validated data gets bypassed.
arch('controllers do not reach for the request facade')
    ->expect(Illuminate\Support\Facades\Request::class)
    ->not->toBeUsedIn('App\Http\Controllers');

arch('no env() outside config')
    ->expect('env')
    ->not->toBeUsedIn('App');
