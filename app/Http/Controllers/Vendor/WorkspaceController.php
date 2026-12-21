<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\TicketStatus;
use App\Models\CustomerInvoice;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\VendorCustomer;
use App\Models\VendorSetting;
use App\Models\VendorStaff;
use App\Support\Tenancy\VendorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class WorkspaceController
{
    public function show(VendorContext $context): View
    {
        abort_unless($context->hasVendor(), 403);
        $settings = VendorSetting::current();

        return view('workspace', [
            'vendor' => $context->vendor(),
            'settings' => $settings,
            'steps' => TicketStatus::options(),
            'types' => ServiceType::query()->active()->orderBy('name')->get(),
            'checks' => [
                'Branding' => ['settings.edit', filled($settings->display_name)],
                'Service types' => ['service-types.index', ServiceType::query()->active()->exists()],
                'Team' => ['staff.index', VendorStaff::query()->exists()],
                'First ticket' => ['tickets.index', Ticket::query()->exists()],
            ],
        ]);
    }

    public function update(Request $request, VendorContext $context): RedirectResponse
    {
        abort_unless($context->hasVendor(), 403);
        $data = $request->validate([
            'website' => ['nullable', 'url:https', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'tracking_enabled' => ['required', 'boolean'],
            'show_items' => ['required', 'boolean'],
            'show_delivery' => ['required', 'boolean'],
            'email_updates' => ['required', 'boolean'],
            'sms_updates' => ['required', 'boolean'],
            'all_steps' => ['required', 'boolean'],
            'show_notes' => ['required', 'boolean'],
            'bookings' => ['required', 'boolean'],
            'chat' => ['required', 'boolean'],
            'names' => ['array:'.implode(',', array_column(TicketStatus::cases(), 'value'))],
            'names.*' => ['nullable', 'string', 'max:48'],
            'defaults' => ['array'],
            'defaults.*.design' => ['required', 'in:Standard,Private,QR only'],
            'defaults.*.stock' => ['required', 'integer', 'between:0,4'],
            'sizes' => ['array', 'list', 'max:4'],
            'sizes.*' => ['array:width,height'],
            'sizes.*.width' => ['nullable', 'required_with:sizes.*.height', 'integer', 'between:50,120'],
            'sizes.*.height' => ['nullable', 'required_with:sizes.*.width', 'integer', 'between:25,120'],
        ]);
        $settings = VendorSetting::current();
        $settings->website = $data['website'] ?? null;
        foreach (['tracking_enabled', 'show_items', 'show_delivery', 'show_notes', 'email_updates', 'sms_updates', 'all_steps'] as $option) {
            $settings->{$option} = $request->boolean($option);
        }
        $settings->bookings_enabled = $request->boolean('bookings');
        $settings->chat_enabled = $request->boolean('chat');
        $settings->step_names = array_filter($data['names'] ?? []);
        $settings->label_sizes = collect($data['sizes'] ?? [])
            ->filter(fn ($size) => filled($size['width'] ?? null) && filled($size['height'] ?? null))
            ->map(fn ($size) => [(int) $size['width'], (int) $size['height']])->unique()->values()->all();
        DB::transaction(function () use ($settings, $context, $data): void {
            foreach (ServiceType::query()->active()->get() as $type) {
                $default = $data['defaults'][$type->uuid] ?? null;
                if ($default === null) {
                    continue;
                }
                $slot = (int) $default['stock'];
                $row = $data['sizes'][$slot - 1] ?? null;
                $type->label_default = [
                    'design' => $default['design'],
                    'stock' => $slot && filled($row['width'] ?? null) ? [(int) $row['width'], (int) $row['height']] : [60, 40],
                ];
                $type->save();
            }
            $settings->save();
            $context->vendor()->update(['timezone' => $data['timezone']]);
        });

        return to_route('vendor.welcome')->with('saved', true);
    }

    public function audit(VendorContext $context): View
    {
        abort_unless($context->hasVendor(), 403);
        // Filter by the audited resource's tenant, never by the actor alone.
        $rows = DB::table('audits')->where(function ($query): void {
            foreach ([Ticket::class, VendorCustomer::class, VendorSetting::class, ServiceType::class, CustomerInvoice::class] as $model) {
                $query->orWhere(function ($group) use ($model): void {
                    $group->where('auditable_type', (new $model)->getMorphClass())
                        ->whereIn('auditable_id', $model::query()->select('id'));
                });
            }
        })->select('created_at', 'event', 'auditable_type', 'auditable_id', 'user_id')->orderByDesc('id')->paginate(40);

        return view('activity', ['rows' => $rows, 'back' => route('vendor.welcome')]);
    }
}
