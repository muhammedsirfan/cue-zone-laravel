<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Enums\FoundationRole;
use App\Enums\PaymentMethod;
use App\Enums\ProjectRole;
use App\Enums\VendorStatus;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\SubscriptionAlert;
use App\Support\Tenancy\VendorStarterKit;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Platform billing (SRS FR-PL): onboarding a vendor onto a plan, recording a
 * monthly payment by hand, and the daily status check that moves a vendor
 * through Trial, Active, Due soon, Overdue and Suspended.
 *
 * Billing is monthly only. A subscription's `renews_on` is the next due date;
 * the vendor is paid up until the day before it.
 */
final class Billing
{
    /** Reminders go out this many days before the due date. */
    public const int DUE_SOON_DAYS = 7;

    /**
     * Create the vendor, its subscription and its Vendor Admin in one go.
     *
     * @param  array{
     *     name: string, industry_id: ?int, contact_name: ?string, email: ?string, phone: ?string, address: ?string,
     *     country_code: string, currency: string, timezone: string,
     *     plan_id: int, offer_id: ?int, starts_on: string, grace_days: int,
     *     admin_name: string, admin_email: string, admin_password?: string,
     *     first_payment: bool, payment_method: ?string, payment_reference: ?string
     * }  $data
     */
    public static function onboard(array $data, User $actor, ?CarbonInterface $today = null): Vendor
    {
        $today ??= Date::today();

        return DB::transaction(function () use ($data, $actor, $today): Vendor {
            $plan = Plan::query()->findOrFail($data['plan_id']);
            $offer = $data['offer_id'] === null ? null : $plan->offers()->findOrFail($data['offer_id']);
            $startsOn = Date::parse($data['starts_on'])->startOfDay();

            $vendor = Vendor::query()->create([
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
                'status' => VendorStatus::Active,
                'industry_id' => $data['industry_id'],
                'contact_name' => $data['contact_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'country_code' => $data['country_code'],
                'currency' => $data['currency'],
                'timezone' => $data['timezone'],
            ]);

            // A trial runs first and the first charge falls due the day after it;
            // without one, the first month is due on the start date.
            $trialEndsOn = $plan->trial_days > 0 ? $startsOn->copy()->addDays($plan->trial_days - 1) : null;

            $subscription = $vendor->subscription()->create([
                'plan_id' => $plan->id,
                'offer_id' => $offer?->id,
                'monthly_amount' => StaffPricing::amount($plan, $offer, 1),
                'currency' => $plan->currency,
                'starts_on' => $startsOn,
                'trial_ends_on' => $trialEndsOn,
                'renews_on' => $trialEndsOn?->copy()->addDay() ?? $startsOn,
                'grace_days' => $data['grace_days'],
            ]);

            $admin = new User;
            $admin->forceFill([
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => Hash::make($data['admin_password'] ?? \Illuminate\Support\Str::random(64)),
                'status' => 1,
                'email_verified_at' => isset($data['admin_password']) ? now() : null,
                'vendor_id' => $vendor->id,
            ])->save();
            $admin->assignRole(ProjectRole::VendorAdmin->value);
            if (! isset($data['admin_password'])) {
                DB::table('vendor_invitations')->insert([
                    'vendor_id' => $vendor->id,
                    'user_id' => $admin->id,
                    'fingerprint' => self::invitationFingerprint($admin),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            VendorStarterKit::install($vendor);

            if ($data['first_payment']) {
                self::markPaid($subscription, [
                    'amount' => (string) $subscription->monthly_amount,
                    'paid_on' => $today->toDateString(),
                    'method' => $data['payment_method'] ?? PaymentMethod::BankTransfer->value,
                    'reference' => $data['payment_reference'],
                    'notes' => null,
                ], $actor, $today);
            } else {
                self::refresh($vendor->setRelation('subscription', $subscription), $today, notify: false);
            }

            return $vendor;
        });
    }

    /** The monthly charge for a plan, with the offer applied when given. */
    public static function invitationFingerprint(User $user): string
    {
        return hash('sha256', $user->email.'|'.$user->getAuthPassword());
    }

    public static function priceFor(Plan $plan, ?Offer $offer): string
    {
        return $offer instanceof Offer ? $offer->priceFor($plan) : (string) $plan->monthly_price;
    }

    /**
     * Record one month paid ("Mark as paid") and move the due date forward.
     *
     * @param  array{amount: string, paid_on: string, method: string, reference: ?string, notes: ?string}  $data
     */
    public static function markPaid(Subscription $subscription, array $data, ?User $actor, ?CarbonInterface $today = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($subscription, $data, $actor, $today): SubscriptionPayment {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $periodFrom = $subscription->renews_on->copy();
            $nextDue = $periodFrom->copy()->addMonthNoOverflow();

            $payment = $subscription->payments()->create([
                'vendor_id' => $subscription->vendor_id,
                'receipt_number' => 'TMP-'.Str::random(24),
                'amount' => $data['amount'],
                'currency' => $subscription->currency,
                'paid_on' => $data['paid_on'],
                'method' => $data['method'],
                'reference' => $data['reference'],
                'notes' => $data['notes'],
                'period_from' => $periodFrom,
                'period_to' => $nextDue->copy()->subDay(),
                'recorded_by' => $actor?->id,
            ]);
            $payment->update(['receipt_number' => sprintf('QZ-%s-%06d', $payment->paid_on->format('Y'), $payment->id)]);

            $subscription->update(['renews_on' => $nextDue, 'last_alert' => null]);

            $vendor = $subscription->vendor;
            self::refresh($vendor->setRelation('subscription', $subscription), $today ?? Date::today(), notify: false);

            return $payment;
        });
    }

    /** Where a subscription stands on the given day. */
    public static function statusFor(Subscription $subscription, CarbonInterface $today): VendorStatus
    {
        $dueOn = $subscription->renews_on;

        if ($today->gt($subscription->graceEndsOn())) {
            return VendorStatus::Suspended;
        }

        if ($today->gt($dueOn)) {
            return VendorStatus::Overdue;
        }

        if ($today->diffInDays($dueOn) < self::DUE_SOON_DAYS) {
            return VendorStatus::DueSoon;
        }

        return $subscription->isInTrial($today) ? VendorStatus::Trial : VendorStatus::Active;
    }

    /**
     * Bring a vendor's status in line with its subscription and send any
     * reminder that is due. A vendor suspended or deactivated by hand is left
     * alone.
     */
    public static function refresh(Vendor $vendor, CarbonInterface $today, bool $notify = true): void
    {
        $subscription = $vendor->subscription;

        if (! $subscription instanceof Subscription || $vendor->status === VendorStatus::Deactivated || $vendor->suspended_reason === 'manual') {
            return;
        }

        $status = self::statusFor($subscription, $today);

        $vendor->update([
            'status' => $status,
            'suspended_reason' => $status === VendorStatus::Suspended ? 'non_payment' : null,
        ]);

        $stage = self::alertStage($status, $subscription, $today);

        if ($notify && $stage !== null && $subscription->last_alert !== $stage) {
            $subscription->update(['last_alert' => $stage]);
            self::alert($vendor, $subscription, $subscription->isInTrial($today) ? VendorStatus::Trial : $status);
        }
    }

    public static function suspend(Vendor $vendor): void
    {
        $vendor->update(['status' => VendorStatus::Suspended, 'suspended_reason' => 'manual']);
    }

    public static function reactivate(Vendor $vendor, ?CarbonInterface $today = null): void
    {
        $vendor->update(['status' => VendorStatus::Active, 'suspended_reason' => null]);
        self::refresh($vendor, $today ?? Date::today(), notify: false);
    }

    /**
     * Which reminder applies today: 7, 3 and 1 day(s) before the due date, then
     * overdue, then suspended. Keyed by due date so each fires once per cycle.
     */
    private static function alertStage(VendorStatus $status, Subscription $subscription, CarbonInterface $today): ?string
    {
        $due = $subscription->renews_on->toDateString();

        return match ($status) {
            VendorStatus::DueSoon => match (true) {
                $today->diffInDays($subscription->renews_on) <= 1 => "due_1:{$due}",
                $today->diffInDays($subscription->renews_on) <= 3 => "due_3:{$due}",
                default => "due_7:{$due}",
            },
            VendorStatus::Overdue => "overdue:{$due}",
            VendorStatus::Suspended => "suspended:{$due}",
            default => null,
        };
    }

    private static function alert(Vendor $vendor, Subscription $subscription, VendorStatus $status): void
    {
        $vendorAdmins = User::query()->where('vendor_id', $vendor->id)->whereHas('roles', fn (\Illuminate\Contracts\Database\Query\Builder $role) => $role->where('name', ProjectRole::VendorAdmin->value))->get();
        $superAdmins = User::query()->whereNull('vendor_id')->whereHas('roles', fn (\Illuminate\Contracts\Database\Query\Builder $role) => $role->where('name', FoundationRole::Admin->value))->get();

        Notification::send($vendorAdmins, new SubscriptionAlert($vendor, $subscription, $status, forPlatform: false));
        Notification::send($superAdmins, new SubscriptionAlert($vendor, $subscription, $status, forPlatform: true));
    }
}
