<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerErasureRequest;
use App\Support\Privacy\CustomerEraser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Laravel\Telescope\Telescope;

/**
 * Erases a customer, or every customer with a pending erasure request.
 *
 * Deliberately a command rather than an endpoint. Retention duties can override
 * a request to be erased, so someone has to decide the obligation has expired
 * before this runs. `--dry-run` is what they should run first.
 */
#[Description('Erase a customer, or every customer with a pending erasure request')]
#[Signature('customers:erase
    {uuid? : The customer uuid}
    {--pending : Process every pending erasure request}
    {--dry-run : Report what would be erased and stop}
    {--force : Skip the confirmation prompt}')]
final class EraseCustomer extends Command
{
    public function handle(CustomerEraser $eraser): int
    {
        // Telescope records a command's arguments when it terminates, which here
        // is the identity of the person being erased.
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $uuid = $this->argument('uuid');
        $pending = (bool) $this->option('pending');
        $hasUuid = is_string($uuid) && $uuid !== '';

        if ($pending && $hasUuid) {
            $this->components->error('Give either a customer uuid or --pending, not both.');

            return self::FAILURE;
        }

        if (! $pending && ! $hasUuid) {
            $this->components->error('Give a customer uuid, or --pending.');

            return self::FAILURE;
        }

        $customers = $pending ? $this->pendingCustomers() : $this->findByUuid((string) $uuid);

        if ($customers->isEmpty()) {
            if ($pending) {
                $this->components->info('No pending erasure requests.');

                return self::SUCCESS;
            }

            $this->components->error('No such customer.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $this->confirmed($customers, $pending)) {
            $this->components->warn('Aborted.');

            return self::FAILURE;
        }

        $refused = false;

        foreach ($customers as $customer) {
            $this->components->info("Customer {$customer->uuid}");

            $report = $eraser->erase($customer, $dryRun);

            if ($report->isRefused()) {
                foreach ($report->refusals as $refusal) {
                    $this->components->error("Refused [{$refusal->code}]: {$refusal->message}");
                }

                $refused = true;

                continue;
            }

            if ($report->alreadyErased) {
                $this->components->twoColumnDetail('status', 'already erased');

                continue;
            }

            foreach ($report->counts as $label => $count) {
                $this->components->twoColumnDetail($label, (string) $count);
            }

            if (! $dryRun) {
                $this->components->twoColumnDetail('external subscriptions removed', (string) $report->filesPurged);
            }
        }

        if ($refused) {
            $this->components->error('Some customers were not erased.');

            return self::FAILURE;
        }

        $this->components->info($dryRun ? 'Dry run: nothing was changed.' : 'Erased.');

        return self::SUCCESS;
    }

    /** @return Collection<int, Customer> */
    private function pendingCustomers(): Collection
    {
        return CustomerErasureRequest::query()
            ->pending()
            ->with('customer')
            ->get()
            ->map(fn (CustomerErasureRequest $request): ?Customer => $request->customer)
            ->filter()
            ->unique(fn (Customer $customer): int => (int) $customer->getKey())
            ->values();
    }

    /** @return Collection<int, Customer> */
    private function findByUuid(string $uuid): Collection
    {
        return Customer::withTrashed()->where('uuid', $uuid)->get();
    }

    /** @param  Collection<int, Customer>  $customers */
    private function confirmed(Collection $customers, bool $pending): bool
    {
        if ($this->option('force')) {
            return true;
        }

        // Irreversible, so refuse to guess in a script. --force is the explicit
        // opt-in a scheduler or CI run has to make.
        if (! $this->input->isInteractive()) {
            $this->components->error('Refusing to erase non-interactively without --force.');

            return false;
        }

        $question = $pending
            ? "Permanently erase {$customers->count()} customer(s) with a pending erasure request? This cannot be undone."
            : "Permanently erase customer {$customers->first()?->uuid}? This cannot be undone.";

        return $this->confirm($question, false);
    }
}
