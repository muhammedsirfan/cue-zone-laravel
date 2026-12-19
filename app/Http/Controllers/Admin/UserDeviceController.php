<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\DevicePlatformEnum;
use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\UserDevice;
use App\Support\DataTable\DataTable;
use App\Support\DataTable\HasDataTable;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Spatie\QueryBuilder\AllowedFilter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Inventory of registered push devices, plus the admin-side enable toggle.
 * Devices are created by clients, so there is no create page or permission.
 */
final class UserDeviceController extends Controller
{
    use HasDataTable;

    public function index()
    {
        GateHelper::read(FoundationEntity::Devices);

        return Inertia::render('admin/devices/index', [
            'devices' => Inertia::defer(fn (): array => $this->devicesTable()->toArray()),
        ]);
    }

    public function updateCell(Request $request, UserDevice $device): JsonResponse
    {
        GateHelper::update(FoundationEntity::Devices);

        $field = $request->input('field');

        $validator = Validator::make($request->all(), [
            'field' => ['required', 'string', 'in:status,push_enabled'],
            'value' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $device->update([$field => $request->boolean('value')]);

        return response()->json(['value' => $device->{$field}]);
    }

    public function destroy(UserDevice $device, TopicSubscriber $topics): RedirectResponse
    {
        GateHelper::delete(FoundationEntity::Devices);

        // Before the row goes: once it is gone we no longer hold the token, so
        // the device would stay subscribed at Firebase forever.
        $topics->releaseDevice($device);

        $device->delete();

        Toast::success('Device removed successfully.');

        return back();
    }

    public function bulkDestroy(Request $request, TopicSubscriber $topics): RedirectResponse
    {
        GateHelper::delete(FoundationEntity::Devices);

        $deleted = $this->deleteSelected(
            $request,
            UserDevice::class,
            static fn (UserDevice $device) => $topics->releaseDevice($device),
        );

        Toast::success("{$deleted} device(s) removed successfully.");

        return back();
    }

    public function export(Request $request): BinaryFileResponse|StreamedResponse
    {
        GateHelper::read(FoundationEntity::Devices);

        $columns = [
            'user_name' => 'User',
            'platform' => 'Platform',
            'device_name' => 'Device',
            'app_version' => 'App Version',
            'last_used_at' => 'Last Active',
            'token_refreshed_at' => 'Token Refreshed',
            'status' => 'Status',
        ];

        return $request->query('format') === 'xlsx'
            ? $this->devicesTable()->toXlsx('devices', $columns)
            : $this->devicesTable()->toCsv('devices', $columns);
    }

    private function devicesTable(): DataTable
    {
        return $this->dataTable(UserDevice::query()->with('user'))
            ->allowedFilters([
                AllowedFilter::partial('user.name'),
                AllowedFilter::partial('device_name'),
                AllowedFilter::exact('platform'),
                AllowedFilter::exact('app_version'),
                AllowedFilter::exact('push_enabled'),
                AllowedFilter::exact('status'),
            ])
            ->dateRangeFilter('last_used_at')
            ->dateRangeFilter('token_refreshed_at')
            ->globalSearch(['device_name', 'device_model', 'browser'])
            ->allowedSorts(['platform', 'app_version', 'last_used_at', 'token_refreshed_at', 'created_at'])
            ->defaultSort('-last_used_at')
            ->transform(fn (UserDevice $device): array => [
                ...$device->toArray(),
                'user_name' => $device->user?->name,
                'user_email' => $device->user?->email,
                'platform_label' => $device->platform instanceof DevicePlatformEnum
                    ? $device->platform->label()
                    : (string) $device->platform,
                'is_dead' => $device->failed_at !== null,
                // Warns an operator before the token hits the prune cutoff.
                'is_token_stale' => $device->token_refreshed_at !== null
                    && $device->token_refreshed_at->lt(now()->subDays((int) config('push.stale_token_days', 60))),
            ]);
    }
}
