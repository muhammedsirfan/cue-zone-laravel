<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccessScope;
use App\Enums\VendorPermission;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tickets\TicketLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class EntryController
{
    public function scan(Request $request): View|RedirectResponse
    {
        abort_if(VendorAccess::scope($request->user(), VendorPermission::TicketsView) === AccessScope::None, 403);
        if ($request->isMethod('get')) {
            return view('staff-scan');
        }

        return to_route('scan.show', $this->token($request, 'label', 's'));
    }

    public function track(Request $request): RedirectResponse
    {
        return to_route('tracking.show', $this->token($request, 'link', 't'));
    }

    public function book(Request $request): RedirectResponse
    {
        $data = $request->validate(['slug' => ['required', 'alpha_dash:ascii', 'max:120']]);

        return to_route('booking.create', $data['slug']);
    }

    private function token(Request $request, string $field, string $prefix): string
    {
        $value = $request->validate([$field => ['required', 'string', 'max:512']])[$field];
        $path = parse_url($value, PHP_URL_PATH);
        if (is_string($path) && preg_match('~^(?:.*/'.$prefix.'/)?('.TicketLinks::PATTERN.')/?$~D', $path, $matches)) {
            return $matches[1];
        }

        throw ValidationException::withMessages([$field => 'Check that you used the correct QR link.']);
    }
}
