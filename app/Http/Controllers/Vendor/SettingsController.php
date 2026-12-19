<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Helpers\FileHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\SettingsRequest;
use App\Models\Ticket;
use App\Models\VendorSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Shop branding and contact details (SRS FR-VN-2). */
final class SettingsController extends Controller
{
    public function edit(): Response
    {
        $settings = VendorSetting::current();

        return Inertia::render('vendor/settings/branding', [
            'settings' => [
                ...$settings->only(['display_name', 'logo', 'brand_color', 'phone', 'email', 'address', 'tax_number', 'tax_percent', 'ticket_terms', 'ticket_prefix']),
                'logo_url' => $settings->logoUrl(),
            ],
            'prefixLocked' => Ticket::query()->exists(),
        ]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $settings = VendorSetting::current();
        $data = $request->validated();

        $logo = FileHelper::promoteToPublic($data['logo'] ?? null, 'vendor_logo', $request->user()->id);
        if ($settings->logo !== null && $settings->logo !== $logo) {
            FileHelper::delete($settings->logo);
        }

        $settings->update([
            'display_name' => $data['display_name'] ?? null,
            'logo' => $logo,
            'brand_color' => $data['brand_color'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'tax_number' => $data['tax_number'] ?? null,
            'tax_percent' => $data['tax_percent'] ?? 0,
            'ticket_terms' => $data['ticket_terms'] ?? null,
            // Numbers already handed out must keep meaning the same ticket.
            'ticket_prefix' => Ticket::query()->exists() ? $settings->ticket_prefix : $data['ticket_prefix'],
        ]);

        Toast::success('Branding saved.');

        return to_route('vendor.settings.edit');
    }
}
