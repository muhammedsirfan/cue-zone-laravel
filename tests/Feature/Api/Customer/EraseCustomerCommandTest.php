<?php

declare(strict_types=1);

use App\Enums\ErasureRequestStatusEnum;
use App\Models\Customer;
use App\Models\CustomerErasureRequest;

function pendingErasureFor(Customer $customer): CustomerErasureRequest
{
    return CustomerErasureRequest::query()->create([
        'customer_id' => $customer->id,
        'status' => ErasureRequestStatusEnum::Pending,
        'requested_at' => now(),
    ]);
}

it('erases one customer by uuid', function (): void {
    $customer = Customer::factory()->create();

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--force' => true])->assertExitCode(0);

    expect($customer->fresh()->erased_at)->not->toBeNull();
});

it('reports a dry run and changes nothing', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer);

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--dry-run' => true])
        ->expectsOutputToContain('Dry run')
        ->assertExitCode(0);

    expect($customer->fresh()->erased_at)->toBeNull()
        ->and($customer->tokens()->count())->toBe(1);
});

it('processes every pending request and nothing else', function (): void {
    $first = Customer::factory()->inactive()->create();
    $second = Customer::factory()->inactive()->create();
    $bystander = Customer::factory()->create();
    pendingErasureFor($first);
    pendingErasureFor($second);

    $this->artisan('customers:erase', ['--pending' => true, '--force' => true])->assertExitCode(0);

    expect($first->fresh()->erased_at)->not->toBeNull()
        ->and($second->fresh()->erased_at)->not->toBeNull()
        ->and($bystander->fresh()->erased_at)->toBeNull()
        ->and(CustomerErasureRequest::query()->pending()->count())->toBe(0);
});

it('finds a customer who has already been soft deleted', function (): void {
    $customer = Customer::factory()->create();
    $customer->delete();

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--force' => true])->assertExitCode(0);

    expect(Customer::withTrashed()->find($customer->id)->erased_at)->not->toBeNull();
});

it('fails for an unknown uuid', function (): void {
    $this->artisan('customers:erase', ['uuid' => 'ffffffff-ffff-ffff-ffff-ffffffffffff', '--force' => true])
        ->assertExitCode(1);
});

it('needs a uuid or --pending, and not both', function (): void {
    $customer = Customer::factory()->create();

    $this->artisan('customers:erase')->assertExitCode(1);
    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--pending' => true, '--force' => true])->assertExitCode(1);

    expect($customer->fresh()->erased_at)->toBeNull();
});

it('succeeds quietly when nothing is pending', function (): void {
    $this->artisan('customers:erase', ['--pending' => true, '--force' => true])->assertExitCode(0);
});

it('asks before erasing, and does nothing on a no', function (): void {
    $customer = Customer::factory()->create();

    $this->artisan('customers:erase', ['uuid' => $customer->uuid])
        ->expectsConfirmation("Permanently erase customer {$customer->uuid}? This cannot be undone.", 'no')
        ->assertExitCode(1);

    expect($customer->fresh()->erased_at)->toBeNull();
});

it('refuses to erase non-interactively without --force', function (): void {
    $customer = Customer::factory()->create();

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--no-interaction' => true])->assertExitCode(1);

    expect($customer->fresh()->erased_at)->toBeNull();
});
