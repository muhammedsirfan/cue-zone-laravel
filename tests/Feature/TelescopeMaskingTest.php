<?php

declare(strict_types=1);

use App\Providers\TelescopeServiceProvider;
use App\Support\ProjectConfig;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\Watchers\RequestWatcher;

// Telescope stores request payloads and headers in the clear unless told to
// hide them. The foundation hides credentials; a project adds its own fields
// through config/project/telescope.php without editing a foundation file.

beforeEach(function (): void {
    // Telescope keeps its hidden lists in statics that outlive the app.
    $this->hiddenParameters = Telescope::$hiddenRequestParameters;
    $this->hiddenHeaders = Telescope::$hiddenRequestHeaders;
    $this->hiddenResponse = Telescope::$hiddenResponseParameters;
    $this->filters = Telescope::$filterUsing;
    $this->tagUsing = Telescope::$tagUsing;

    // Outside `local` the provider's filter keeps only failures, which would drop the probe request.
    Telescope::$filterUsing = [];
});

afterEach(function (): void {
    Telescope::$hiddenRequestParameters = $this->hiddenParameters;
    Telescope::$hiddenRequestHeaders = $this->hiddenHeaders;
    Telescope::$hiddenResponseParameters = $this->hiddenResponse;
    Telescope::$filterUsing = $this->filters;
    Telescope::$tagUsing = $this->tagUsing;
    Telescope::stopRecording();
    Telescope::flushEntries();
});

/**
 * Boot Telescope's masks as the app does, then record one request and return
 * what Telescope would have stored for it.
 *
 * @param  array<string, mixed>  $payload
 * @param  array<string, string>  $headers
 * @return array{payload: array<string, mixed>, headers: array<string, string>}
 */
function recordedRequest(array $payload, array $headers, bool $asJson = false): array
{
    ProjectConfig::merge(app('config'));
    new TelescopeServiceProvider(app())->boot();

    $server = collect($headers)
        ->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])
        ->all();

    $request = $asJson
        ? Request::create('/probe', 'POST', server: $server + ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR))
        : Request::create('/probe', 'POST', $payload, server: $server);

    Telescope::startRecording(loadMonitoredTags: false);
    new RequestWatcher([])->recordRequest(new RequestHandled($request, new Response('ok')));

    $entry = collect(Telescope::$entriesQueue)->sole();

    return ['payload' => $entry->content['payload'], 'headers' => $entry->content['headers']];
}

it('hides the credential fields by default', function (): void {
    $recorded = recordedRequest(
        [
            'password' => 'secret-1',
            'password_confirmation' => 'secret-2',
            'current_password' => 'secret-3',
            '_token' => 'csrf-value',
            'token' => 'bearer-ish',
            'code' => '123456',
            'name' => 'Visible Name',
        ],
        ['Authorization' => 'Bearer abc', 'Cookie' => 'session=abc', 'X-CSRF-TOKEN' => 'csrf-value', 'X-XSRF-TOKEN' => 'xsrf-value'],
    );

    expect($recorded['payload'])->toMatchArray([
        'password' => '********',
        'password_confirmation' => '********',
        'current_password' => '********',
        '_token' => '********',
        'token' => '********',
        'code' => '********',
        'name' => 'Visible Name',
    ])->and($recorded['headers'])->toMatchArray([
        'authorization' => '********',
        'cookie' => '********',
        'x-csrf-token' => '********',
        'x-xsrf-token' => '********',
    ]);
});

it('hides the request fields and headers a project lists', function (): void {
    config([
        'project.telescope.hidden.parameters' => ['staff_note', 'national_id'],
        'project.telescope.hidden.headers' => ['X-Api-Key'],
    ]);

    $recorded = recordedRequest(
        ['staff_note' => 'private', 'national_id' => '12345', 'password' => 'secret', 'name' => 'Visible Name'],
        ['X-Api-Key' => 'key-value', 'Authorization' => 'Bearer abc', 'Accept' => 'application/json'],
    );

    expect($recorded['payload'])->toMatchArray([
        'staff_note' => '********',
        'national_id' => '********',
        'password' => '********',
        'name' => 'Visible Name',
    ])->and($recorded['headers'])->toMatchArray([
        'x-api-key' => '********',
        'authorization' => '********',
        'accept' => 'application/json',
    ]);
});

it('leaves a field visible until a project lists it', function (): void {
    $recorded = recordedRequest(['staff_note' => 'private'], []);

    expect($recorded['payload']['staff_note'])->toBe('private');
});

it('hides the same fields in a JSON request body', function (): void {
    config(['project.telescope.hidden.parameters' => ['staff_note']]);

    $recorded = recordedRequest(
        ['password' => 'secret', 'token' => 'bearer-ish', 'staff_note' => 'private', 'name' => 'Visible Name'],
        ['Accept' => 'application/json'],
        asJson: true,
    );

    expect($recorded['payload'])->toMatchArray([
        'password' => '********',
        'token' => '********',
        'staff_note' => '********',
        'name' => 'Visible Name',
    ]);
});

it('matches a project header whatever case the project and the client use', function (): void {
    config(['project.telescope.hidden.headers' => ['X-API-KEY', 'X-Tenant-Secret']]);

    $recorded = recordedRequest([], ['x-api-key' => 'key-value', 'X-TENANT-SECRET' => 'tenant-value', 'AUTHORIZATION' => 'Bearer abc']);

    expect($recorded['headers'])->toMatchArray([
        'x-api-key' => '********',
        'x-tenant-secret' => '********',
        'authorization' => '********',
    ]);
});

it('hides a plain-text token in a recorded response', function (): void {
    // Sign-in answers carry a bearer token; a recorded one could be replayed.
    config(['project.telescope.hidden.response' => ['data.api_key']]);
    ProjectConfig::merge(app('config'));
    new TelescopeServiceProvider(app())->boot();

    Telescope::startRecording(loadMonitoredTags: false);
    new RequestWatcher([])->recordRequest(new RequestHandled(
        Request::create('/probe', 'POST'),
        new JsonResponse(['data' => ['token' => 'plain-token', 'api_key' => 'project-key', 'name' => 'Ada']]),
    ));

    $response = collect(Telescope::$entriesQueue)->sole()->content['response'];

    expect($response['data']['token'])->toBe('********')
        ->and($response['data']['api_key'])->toBe('********')
        ->and($response['data']['name'])->toBe('Ada');
});

it('masks secret query values in the recorded request uri', function (): void {
    config(['project.telescope.hidden.parameters' => ['staff_note']]);
    ProjectConfig::merge(app('config'));
    new TelescopeServiceProvider(app())->boot();

    Telescope::startRecording(loadMonitoredTags: false);
    new RequestWatcher([])->recordRequest(new RequestHandled(
        Request::create('/probe?PASSWORD=secret&staff_note=private&keep=1', 'DELETE'),
        new Response('ok'),
    ));

    $uri = collect(Telescope::$entriesQueue)->sole()->content['uri'];

    expect($uri)->not->toContain('secret')
        ->and($uri)->not->toContain('private')
        ->and($uri)->toContain('keep=1');
});

it('masks the recorded request uri in local, where the filter keeps everything', function (): void {
    $environment = app()['env'];
    app()->detectEnvironment(fn (): string => 'local');

    try {
        $provider = new TelescopeServiceProvider(app());
        $provider->register();
        ProjectConfig::merge(app('config'));
        $provider->boot();

        Telescope::startRecording(loadMonitoredTags: false);
        new RequestWatcher([])->recordRequest(new RequestHandled(
            Request::create('/probe?password=secret&token=abc&keep=1', 'DELETE'),
            new Response('ok'),
        ));

        $uri = collect(Telescope::$entriesQueue)->sole()->content['uri'];
    } finally {
        app()->detectEnvironment(fn (): string => $environment);
    }

    expect($uri)->not->toContain('secret')
        ->and($uri)->not->toContain('abc')
        ->and($uri)->toContain('keep=1');
});
