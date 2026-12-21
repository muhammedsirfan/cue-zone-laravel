<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\ProjectRole;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\StaffRequest;
use App\Models\User;
use App\Models\VendorRole;
use App\Models\VendorStaff;
use App\Support\Billing\PlanLimits;
use App\Support\Billing\StaffPricing;
use App\Support\Tenancy\VendorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

/** Staff logins of one vendor (SRS FR-VN-6). */
final class StaffController extends Controller
{
    public function index(VendorContext $context): Response
    {
        $profiles = VendorStaff::query()->with('role')->get()->keyBy('user_id');

        return Inertia::render('vendor/staff/index', [
            'staff' => User::query()->where('vendor_id', $context->id())->with('roles')->orderBy('name')->get()->map(fn (User $user): array => [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'is_admin' => $user->hasRole(ProjectRole::VendorAdmin->value),
                'role' => $profiles->get($user->id)?->role?->name,
                'vendor_role_id' => $profiles->get($user->id)?->role?->uuid,
                'job_title' => $profiles->get($user->id)?->job_title,
                'phone' => $profiles->get($user->id)?->phone,
            ]),
            'roles' => VendorRole::query()->orderBy('name')->get()->map(fn (VendorRole $role): array => ['label' => $role->name, 'value' => $role->uuid]),
            'limit' => PlanLimits::users(),
        ]);
    }

    public function store(StaffRequest $request, VendorContext $context): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $context): void {
            $subscription = StaffPricing::lock($context->id());
            if ((int) $data['status'] === 1) {
                PlanLimits::ensureRoomForUser();
            }
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'status' => (int) $data['status'],
                'email_verified_at' => now(),
                'vendor_id' => $context->id(),
            ])->save();
            $user->assignRole(ProjectRole::VendorStaff->value);

            $this->saveProfile($user, $data);
            StaffPricing::refresh($subscription);
        });

        Toast::success('Staff member added. Share their login with them.');

        return to_route('vendor.staff.index');
    }

    public function update(StaffRequest $request, User $staff, VendorContext $context): RedirectResponse
    {
        $this->ensureEditable($staff, $context);
        $data = $request->validated();

        DB::transaction(function () use ($staff, $data): void {
            $subscription = StaffPricing::lock($staff->vendor_id);
            $staff->refresh();
            if ($staff->status !== 1 && (int) $data['status'] === 1) {
                PlanLimits::ensureRoomForUser();
            }
            $staff->forceFill(['name' => $data['name'], 'email' => $data['email'], 'status' => (int) $data['status']]);
            if (filled($data['password'] ?? null)) {
                $staff->password = Hash::make($data['password']);
            }
            $staff->save();

            $this->saveProfile($staff, $data);
            if ($staff->wasChanged('status')) {
                StaffPricing::refresh($subscription);
            }
        });

        Toast::success('Staff member updated.');

        return to_route('vendor.staff.index');
    }

    public function destroy(User $staff, VendorContext $context): RedirectResponse
    {
        $this->ensureEditable($staff, $context);

        DB::transaction(function () use ($staff): void {
            $subscription = StaffPricing::lock($staff->vendor_id);
            $staff->delete();
            StaffPricing::refresh($subscription);
        });

        Toast::success('Staff member removed.');

        return to_route('vendor.staff.index');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveProfile(User $user, array $data): void
    {
        VendorStaff::query()->updateOrCreate(['user_id' => $user->id], [
            'vendor_role_id' => VendorRole::query()->where('uuid', $data['vendor_role_id'])->value('id'),
            'job_title' => $data['job_title'] ?? null,
            'phone' => $data['phone'] ?? null,
        ]);
    }

    /** Another vendor's user, or the Vendor Admin's own account, is out of reach here. */
    private function ensureEditable(User $staff, VendorContext $context): void
    {
        abort_unless($staff->vendor_id === $context->id(), 404);
        abort_if($staff->hasRole(ProjectRole::VendorAdmin->value), 403);
    }
}
