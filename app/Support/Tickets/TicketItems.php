<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\User;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The items on a ticket. They can be edited until the repair starts and removed
 * until the estimate; one must always remain. Every change rewrites the
 * ticket's copy of the first item and bumps its version.
 */
final class TicketItems
{
    public const int MAX = 10;

    public const int MAX_ACCESSORIES = 20;

    /**
     * Validation for one item under `$prefix` ("items.*" or "item").
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $prefix): array
    {
        return [
            "{$prefix}.item_type" => ['required', 'string', 'max:80'],
            "{$prefix}.brand" => ['nullable', 'string', 'max:80'],
            "{$prefix}.model" => ['nullable', 'string', 'max:80'],
            "{$prefix}.identifier" => ['nullable', 'string', 'max:80'],
            "{$prefix}.accessories" => ['nullable', 'array', 'max:'.self::MAX_ACCESSORIES],
            "{$prefix}.accessories.*" => ['nullable', 'string', 'max:60'],
            "{$prefix}.condition_notes" => ['nullable', 'string', 'max:2000'],
            "{$prefix}.problem" => ['nullable', 'string', 'max:4000'],
        ];
    }

    /**
     * The stored columns of one item; blanks become null so an edit can clear a field.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function columns(array $input): array
    {
        $text = fn (string $key): ?string => filled($input[$key] ?? null) ? mb_trim((string) $input[$key]) : null;

        return [
            'item_type' => mb_trim((string) $input['item_type']),
            'brand' => $text('brand'),
            'model' => $text('model'),
            'identifier' => $text('identifier'),
            'accessories' => array_values(array_unique(array_filter(array_map(fn (mixed $value): string => mb_trim((string) $value), (array) ($input['accessories'] ?? []))))),
            'condition_notes' => $text('condition_notes'),
            'problem' => $text('problem'),
        ];
    }

    public static function canEdit(Ticket $ticket): bool
    {
        return $ticket->isOpen() && ($ticket->status->step() ?? PHP_INT_MAX) < (int) TicketStatus::Repair->step();
    }

    public static function canRemove(Ticket $ticket): bool
    {
        return $ticket->isOpen() && ($ticket->status->step() ?? PHP_INT_MAX) < (int) TicketStatus::Estimate->step();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function add(Ticket $ticket, array $input, User $user, ?int $version = null): TicketItem
    {
        return self::change($ticket, $user, $version, false, function () use ($ticket, $input, $user): TicketItem {
            if ($ticket->items()->count() >= self::MAX) {
                self::fail('item', 'A ticket can hold at most '.self::MAX.' items.');
            }

            // Positions are never reused, so a removed item keeps its place in the history.
            $position = (int) TicketItem::query()->withTrashed()->where('ticket_id', $ticket->id)->max('position') + 1;

            return $ticket->items()->create([...self::columns($input), 'position' => $position, 'created_by' => $user->id]);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function update(Ticket $ticket, TicketItem $item, array $input, User $user, ?int $version = null): TicketItem
    {
        return self::change($ticket, $user, $version, false, function () use ($item, $input): TicketItem {
            $item->update(self::columns($input));

            return $item;
        });
    }

    public static function remove(Ticket $ticket, TicketItem $item, User $user, ?int $version = null): void
    {
        self::change($ticket, $user, $version, true, function () use ($ticket, $item): TicketItem {
            if ($ticket->items()->count() <= 1) {
                self::fail('item', 'A ticket needs at least one item.');
            }

            $item->delete();

            return $item;
        });
    }

    /**
     * Copy the first item to the ticket, and the first problem given. Refused
     * when no item says what is wrong.
     */
    public static function syncMirror(Ticket $ticket): void
    {
        $items = $ticket->items()->get();
        $first = $items->first();

        if (! $first instanceof TicketItem) {
            self::fail('item', 'A ticket needs at least one item.');
        }

        $problem = $items->first(fn (TicketItem $item): bool => filled($item->problem))?->problem;

        if ($problem === null) {
            self::fail('item.problem', 'Say what is wrong with at least one item.');
        }

        $more = $items->count() - 1;

        $ticket->forceFill([
            'item_summary' => Str::limit($first->label().($more > 0 ? " (+{$more} more)" : ''), 250),
            'item_identifier' => $first->identifier,
            'problem' => $problem,
        ]);
    }

    /**
     * @template T of TicketItem
     *
     * @param  callable(): T  $work
     * @return T
     */
    private static function change(Ticket $ticket, User $user, ?int $version, bool $removing, callable $work): TicketItem
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $ticket);

        return DB::transaction(function () use ($ticket, $version, $removing, $work, $user): TicketItem {
            TicketWorkflow::lock($ticket);
            TicketWorkflow::refuseStale($ticket, $version);

            if (! self::canEdit($ticket)) {
                self::fail('item', 'Items can no longer change: the repair has started or the ticket is closed.');
            }

            if ($removing && ! self::canRemove($ticket)) {
                self::fail('item', 'Items cannot be removed once the estimate stage is reached.');
            }

            $result = $work();
            self::syncMirror($ticket);
            $ticket->forceFill(['version' => $ticket->version + 1])->save();

            $ticket->events()->create([
                'user_id' => $user->id,
                'type' => 'items',
                'note' => $removing ? "Removed {$result->label()}" : "Saved {$result->label()}",
            ]);

            return $result;
        });
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
