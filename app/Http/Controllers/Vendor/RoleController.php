<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\VendorPermission;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\VendorRoleRequest;
use App\Models\VendorRole;
use App\Support\Billing\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** The vendor's own job roles (SRS FR-VN-5). */
final class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('vendor/roles/index', [
            'roles' => VendorRole::query()->withCount('staff')->orderBy('name')->get()->map(fn (VendorRole $role): array => [
                'uuid' => $role->uuid,
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $role->permissions,
                'staff_count' => $role->staff_count,
            ]),
            'matrix' => VendorPermission::matrix(),
            'limit' => PlanLimits::roles(),
        ]);
    }

    public function store(VendorRoleRequest $request): RedirectResponse
    {
        PlanLimits::ensureRoomForRole();

        VendorRole::query()->create($this->attributes($request));

        Toast::success('Role created.');

        return to_route('vendor.roles.index');
    }

    public function update(VendorRoleRequest $request, VendorRole $role): RedirectResponse
    {
        $role->update($this->attributes($request));

        Toast::success('Role updated.');

        return to_route('vendor.roles.index');
    }

    public function destroy(VendorRole $role): RedirectResponse
    {
        if ($role->staff()->exists()) {
            Toast::error('Move the staff on this role to another role first.');

            return back();
        }

        $role->delete();

        Toast::success('Role deleted.');

        return to_route('vendor.roles.index');
    }

    /**
     * Permission keys contain a dot ("tickets.view"), which the request turns into nested arrays;
     * flatten them back so they match VendorPermission values.
     *
     * @return array<string, mixed>
     */
    private function attributes(VendorRoleRequest $request): array
    {
        return [...$request->validated(), 'permissions' => Arr::dot($request->validated('permissions'))];
    }
}
