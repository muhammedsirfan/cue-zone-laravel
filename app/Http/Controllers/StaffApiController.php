<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccessScope;
use App\Enums\HoldReason;
use App\Enums\PhotoKind;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Http\Requests\Vendor\RecordRequest;
use App\Http\Requests\Vendor\StoreTicketRequest;
use App\Http\Requests\Vendor\TransitionRequest;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorCustomer;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tickets\SaveTicketRecord;
use App\Support\Tickets\TicketIntake;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketPhotos;
use App\Support\Tickets\TicketStats;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class StaffApiController
{
    private function requireView(Request $request): void
    {
        abort_if(VendorAccess::scope($request->user(), VendorPermission::TicketsView) === AccessScope::None, 403);
    }

    public function me(Request $request): array
    {
        $user = $request->user();

        return [
            'user' => $user->only(['uuid', 'name', 'email']),
            'shop' => $user->vendor->only(['uuid', 'name', 'currency', 'timezone']),
            'permissions' => VendorAccess::map($user),
        ];
    }

    public function dashboard(Request $request): array
    {
        $this->requireView($request);

        return (new TicketStats($request->user()->vendor, $request->user()))->dashboard();
    }

    public function stages(): array
    {
        return TicketStatus::options();
    }

    public function types(Request $request): array
    {
        $this->requireView($request);

        return ServiceType::query()->active()->orderBy('name')->get()->map(fn ($type) => [
            ...$type->only(['uuid', 'name', 'item_identifier_label']),
            'fields' => $type->activeFields()->map(fn ($field) => $field->toSchema())->values(),
        ])->all();
    }

    public function technicians(Request $request): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsAssign);

        return User::query()->where('vendor_id', $request->user()->vendor_id)->orderBy('name')
            ->get()->filter(fn ($user) => $user->isAccountActive())->map->only(['uuid', 'name'])->values()->all();
    }

    public function lookup(Request $request): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::Customers);
        $phone = $request->validate(['phone' => ['required', 'string', 'min:6', 'max:32']])['phone'];

        return VendorCustomer::query()->where('phone', VendorCustomer::normalisePhone($phone))
            ->firstOrFail()->only(['uuid', 'name', 'phone', 'email', 'preferred_language']);
    }

    public function index(Request $request): JsonResponse
    {
        $this->requireView($request);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
        ]);
        $query = VendorAccess::visibleTickets(Ticket::query(), $request->user());
        if (filled($data['q'] ?? null)) {
            $term = addcslashes($data['q'], '\\%_');
            $digits = preg_replace('/\D/', '', $term);
            $query->where(function ($group) use ($term, $digits): void {
                $group->where('number', 'like', "%{$term}%")
                    ->orWhere('item_summary', 'like', "%{$term}%")
                    ->orWhereHas('items', fn ($items) => $items->where('identifier', 'like', "%{$term}%"));
                if ($digits !== '') {
                    $group->orWhereHas('customer', fn ($customer) => $customer->where('phone', 'like', "%{$digits}"));
                }
            });
        }
        if (filled($data['status'] ?? null)) {
            $query->where('status', $data['status']);
        }

        return response()->json($query->latest('id')->paginate(25)->withQueryString()->through(fn ($ticket) => $this->summary($ticket)));
    }

    private function summary(Ticket $ticket): array
    {
        return $ticket->only(['uuid', 'number', 'status', 'version', 'priority', 'item_summary', 'on_hold', 'expected_delivery_on', 'closed_at']);
    }

    public function show(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);

        return [
            ...$this->summary($ticket),
            'customer' => $ticket->customer->only(['uuid', 'name', 'phone']),
            'items' => $ticket->items->map->toPayload(),
            'assigned_to' => $ticket->assignee?->uuid,
            'photos' => $ticket->photos->map->only(['uuid', 'kind', 'created_at']),
            'moves' => TicketWorkflow::availableFor($ticket, $request->user()),
        ];
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $data = $request->validated();
        $type = $request->serviceType();
        abort_unless($type, 422);
        $data['assigned_to'] = filled($data['assigned_to'] ?? null) ? $this->staff($request, $data['assigned_to'])->id : null;
        $data['items'] = array_values($data['items']);
        $ticket = TicketIntake::raise($type, $data, $request->user());

        return response()->json($this->summary($ticket), 201);
    }

    private function staff(Request $request, string $uuid): User
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsAssign);
        $staff = User::query()->where('vendor_id', $request->user()->vendor_id)->where('uuid', $uuid)->firstOrFail();
        abort_unless($staff->isAccountActive(), 422);

        return $staff;
    }

    public function assign(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::TicketsAssign, $ticket);
        $uuid = $request->validate(['assigned_to' => ['present', 'nullable', 'uuid']])['assigned_to'];
        TicketWorkflow::assign($ticket, $uuid ? $this->staff($request, $uuid) : null, $request->user());

        return ['assigned_to' => $uuid];
    }

    public function moves(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);

        return TicketWorkflow::availableFor($ticket, $request->user());
    }

    public function transition(TransitionRequest $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        $data = $request->validated();

        return $this->summary(TicketWorkflow::move($ticket, TicketStatus::from($data['status']), $request->user(), $data));
    }

    public function timeline(Request $request, Ticket $ticket): JsonResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);

        return response()->json($ticket->events()->paginate(50)->through(fn ($event) => $event->only([
            'type', 'from_status', 'to_status', 'note', 'is_public', 'created_at',
        ])));
    }

    public function note(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000'], 'is_public' => ['boolean']]);
        TicketWorkflow::note($ticket, $data['note'], $request->user(), $request->boolean('is_public'));

        return ['saved' => true];
    }

    public function hold(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        $data = $request->validate([
            'reason' => ['required', Rule::enum(HoldReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'version' => ['required', 'integer'],
        ]);
        TicketWorkflow::hold($ticket, HoldReason::from($data['reason']), $data['note'] ?? null, $request->user(), (int) $data['version']);

        return $this->summary($ticket->refresh());
    }

    public function release(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        $version = $request->validate(['version' => ['required', 'integer']])['version'];
        TicketWorkflow::release($ticket, $request->user(), (int) $version);

        return $this->summary($ticket->refresh());
    }

    public function record(RecordRequest $request, Ticket $ticket, string $type): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        SaveTicketRecord::handle($ticket, $type, $request->validated(), $request->user());

        return $this->summary($ticket->refresh());
    }

    public function upload(Request $request, \App\Http\Controllers\Api\UploadController $uploads): JsonResponse
    {
        $this->requireView($request);
        $request->merge(['type' => 'ticket_photo']);

        return $uploads->store($request);
    }

    public function photos(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        $data = $request->validate([
            'kind' => ['required', Rule::enum(PhotoKind::class)],
            'photos' => ['required', 'array', 'min:1', 'max:'.TicketPhotos::LIMIT],
            'photos.*' => ['required', 'uuid', 'distinct'],
        ]);
        TicketPhotos::add($ticket, PhotoKind::from($data['kind']), array_values($data['photos']), $request->user());

        return ['saved' => true];
    }

    public function scan(Request $request, string $token): array
    {
        $ticket = TicketLinks::resolve($token, TicketLinks::SCAN);
        abort_unless($ticket && $ticket->vendor_id === $request->user()->vendor_id, 404);

        return $this->show($request, $ticket);
    }

    public function check(Request $request, Ticket $ticket): array
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::HandoverRecord, $ticket);
        $token = $request->validate(['token' => ['required', 'string', 'max:255']])['token'];
        $scanned = TicketLinks::resolve($token, TicketLinks::SCAN);

        return ['matches' => $scanned?->is($ticket) === true, 'status' => $ticket->status->value];
    }
}
