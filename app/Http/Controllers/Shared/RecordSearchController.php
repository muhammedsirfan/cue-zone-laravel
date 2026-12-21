<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Enums\ActionEnum;
use App\Enums\VendorPermission;
use App\Models\VendorCustomer;
use App\Models\Ticket;
use App\Support\Tenancy\VendorAccess;
use App\Http\Controllers\Controller;
use App\Support\Search\SearchSources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

final class RecordSearchController extends Controller
{
    private const int MINIMUM_TERM_LENGTH = 2;

    private const int HITS_PER_SOURCE = 5;

    /**
     * Record hits for the command palette, grouped per source. A source the
     * user cannot read is skipped, and so is one whose pages do not exist in
     * the user's panel.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $term = mb_trim($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');

        if (mb_strlen($term) < self::MINIMUM_TERM_LENGTH) {
            return response()->json(['groups' => []]);
        }

        $user = $request->user();
        $groups = [];

        if ($request->isMethod('post') && $user->isVendorUser()) {
            $digits = preg_replace('/\D+/', '', $term);
            $safe = addcslashes($term, '\\%_');
            $tickets = VendorAccess::visibleTickets(Ticket::query(), $user)
                ->where(function ($query) use ($safe, $digits): void {
                    $query->where('number', 'like', "%{$safe}%")
                        ->orWhereHas('items', fn ($items) => $items->where('identifier', 'like', "%{$safe}%"));
                    if (strlen($digits) >= 4) {
                        $query->orWhereHas('customer', fn ($customers) => $customers->where('phone', 'like', "%{$digits}"));
                    }
                })->latest('id')->limit(self::HITS_PER_SOURCE)->get()->map(fn (Ticket $ticket) => [
                    'label' => $ticket->number, 'description' => $ticket->item_summary,
                    'url' => route('vendor.tickets.show', $ticket),
                ]);
            if ($tickets->isNotEmpty()) {
                $groups[] = ['label' => 'Tickets', 'items' => $tickets];
            }
            if (VendorAccess::allows($user, VendorPermission::Customers)) {
                $customers = VendorCustomer::query()->where(function ($query) use ($safe, $digits): void {
                    $query->where('name', 'like', "%{$safe}%");
                    if (strlen($digits) >= 4) {
                        $query->orWhere('phone', 'like', "%{$digits}");
                    }
                })->limit(self::HITS_PER_SOURCE)->get()->map(fn (VendorCustomer $customer) => [
                    'label' => $customer->name, 'description' => '...'.substr($customer->phone, -4),
                    'url' => route('vendor.customers.show', $customer),
                ]);
                if ($customers->isNotEmpty()) {
                    $groups[] = ['label' => 'Customers', 'items' => $customers];
                }
            }
        }

        foreach (SearchSources::all() as $source) {
            if (! $user->can($source->entity()->key(ActionEnum::Read))) {
                continue;
            }

            try {
                $items = $source->query($user, $term)
                    ->limit(self::HITS_PER_SOURCE)
                    ->get()
                    ->map(fn (Model $record): array => $source->present($record, $user))
                    ->all();
            } catch (RouteNotFoundException) {
                continue;
            }

            if ($items !== []) {
                $groups[] = ['label' => $source->label(), 'items' => $items];
            }
        }

        return response()->json(['groups' => $groups]);
    }
}
