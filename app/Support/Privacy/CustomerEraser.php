<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use App\Contracts\ErasesCustomerData;
use App\Contracts\PurgesExternalState;
use App\Enums\ErasureRequestStatusEnum;
use App\Enums\StatusEnum;
use App\Models\Customer;
use App\Models\CustomerErasureRequest;
use App\Support\Audit\SecurityAudit;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Telescope\Telescope;
use OwenIt\Auditing\Models\Audit;
use RuntimeException;

/**
 * Removes a customer's personal data, mirroring {@see UserEraser} for the
 * customers table: the identity is anonymised and kept as a soft-deleted row so
 * references stay intact, and everything operational is deleted.
 *
 * Sources that implement {@see \App\Contracts\RefusesErasure} are asked first, in
 * a dry run too; one refusal stops the erasure before anything is purged.
 *
 * Only ever run by an operator through `customers:erase`, never by the customer:
 * whether retention duties allow erasure is a judgement (see
 * `.ai/rules/privacy.md`), so `DELETE me` merely queues a request.
 *
 * Not built on {@see PersonalDataRegistry}: those sources are written against
 * the staff `users` table. Tables a project adds are registered through
 * {@see ErasesCustomerData} instead.
 */
final readonly class CustomerEraser
{
    public function __construct(private TopicSubscriber $topics) {}

    public function erase(Customer $customer, bool $dryRun = false): ErasureReport
    {
        // Telescope records the queries an erasure runs, including the ones that
        // quote the very address being removed.
        if (class_exists(Telescope::class)) {
            return Telescope::withoutRecording(fn (): ErasureReport => $this->run($customer, $dryRun));
        }

        return $this->run($customer, $dryRun);
    }

    /**
     * What stops this customer being erased, for `DELETE me` to answer before it
     * disables the account.
     *
     * @return list<ErasureRefusal>
     */
    public function refusals(Customer $customer): array
    {
        return PersonalDataRegistry::refusals($customer, $this->erasers());
    }

    private function run(Customer $customer, bool $dryRun): ErasureReport
    {
        // Resolved first: a typo in the registry must fail before anything is
        // deleted, not halfway through.
        $erasers = $this->erasers();

        if ($customer->erased_at !== null) {
            $this->closeRequests($customer);

            return ErasureReport::alreadyErased();
        }

        $refusals = PersonalDataRegistry::refusals($customer, $erasers);

        if ($refusals !== []) {
            return ErasureReport::refused($refusals, $dryRun);
        }

        if ($dryRun) {
            return $this->preview($customer, $erasers);
        }

        $previousEmail = (string) $customer->email;

        // Outside the transaction: a purge cannot be rolled back, and each
        // unsubscribe is an HTTP round trip that must not hold the database.
        $purged = 0;

        foreach ($erasers as $eraser) {
            if (is_a($eraser, PurgesExternalState::class, true)) {
                $purged += $eraser::purgeExternalState($customer);
            }
        }

        foreach ($customer->devices()->cursor() as $device) {
            $this->topics->releaseDevice($device);
            $purged++;
        }

        $counts = [];

        DB::transaction(function () use ($customer, $previousEmail, $erasers, &$counts): void {
            $counts['api_tokens'] = $customer->tokens()->delete();
            $counts['devices'] = $customer->devices()->delete();
            $counts['notifications'] = $this->notifications($customer)->delete();

            // Keyed BY the email, so it has to go while the address is still on
            // the row to match against.
            $counts['password_reset_tokens'] = DB::table('customer_password_reset_tokens')
                ->where('email', $previousEmail)
                ->delete();

            foreach ($erasers as $eraser) {
                $counts[$eraser::customerDataLabel()] = $eraser::eraseCustomerData($customer);
            }

            $counts['audits'] = $this->audits($customer)->delete();
            $counts['erasure_requests'] = $this->closeRequests($customer);

            $customer->forceFill([
                'name' => (string) config('privacy.erased.name', 'Deleted user'),
                // Unique by construction, and it frees the real address for a new
                // registration. `.invalid` is reserved by RFC 6761, so nothing can
                // ever attempt delivery to it.
                'email' => 'erased-'.$customer->uuid.'@'.config('privacy.erased.email_domain', 'erased.invalid'),
                'password' => Str::random(64),
                'email_verified_at' => null,
                'locale' => null,
                'status' => StatusEnum::Disabled->value,
                'erased_at' => now(),
            ])->save();

            $customer->delete();
        });

        $report = new ErasureReport($counts, $purged);

        // After the audit rows are gone, and counts only: a receipt naming the
        // erased person would undo the erasure.
        SecurityAudit::record('customer.erased', $customer, $report->toArray());

        return $report;
    }

    /**
     * @param  list<class-string<ErasesCustomerData>>  $erasers
     */
    private function preview(Customer $customer, array $erasers): ErasureReport
    {
        $counts = [
            'api_tokens' => $customer->tokens()->count(),
            'devices' => $customer->devices()->count(),
            'notifications' => $this->notifications($customer)->count(),
            'password_reset_tokens' => DB::table('customer_password_reset_tokens')->where('email', $customer->email)->count(),
        ];

        foreach ($erasers as $eraser) {
            $counts[$eraser::customerDataLabel()] = $eraser::countCustomerData($customer);
        }

        $counts['audits'] = $this->audits($customer)->count();
        $counts['erasure_requests'] = CustomerErasureRequest::query()->pending()->where('customer_id', $customer->getKey())->count();

        return new ErasureReport($counts, dryRun: true);
    }

    /** @return list<class-string<ErasesCustomerData>> */
    private function erasers(): array
    {
        $erasers = array_values(array_unique((array) config('mobile.erasers', [])));

        foreach ($erasers as $eraser) {
            if (! is_string($eraser) || ! is_a($eraser, ErasesCustomerData::class, true)) {
                throw new RuntimeException(
                    'Customer data source ['.(is_string($eraser) ? $eraser : gettype($eraser)).'] does not exist or does not implement ErasesCustomerData.'
                );
            }
        }

        /** @var list<class-string<ErasesCustomerData>> $erasers */
        return $erasers;
    }

    private function closeRequests(Customer $customer): int
    {
        return CustomerErasureRequest::query()
            ->pending()
            ->where('customer_id', $customer->getKey())
            ->update(['status' => ErasureRequestStatusEnum::Done->value, 'processed_at' => now()]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<DatabaseNotification> */
    private function notifications(Customer $customer)
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $customer->getMorphClass())
            ->where('notifiable_id', $customer->getKey());
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Audit> */
    private function audits(Customer $customer)
    {
        return Audit::query()
            ->where('auditable_type', $customer->getMorphClass())
            ->where('auditable_id', $customer->getKey());
    }
}
