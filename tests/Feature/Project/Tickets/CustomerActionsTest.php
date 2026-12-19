<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Models\CallbackRequest;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\Vendor;
use App\Notifications\TicketActivity;
use App\Support\Tickets\TicketLinks;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $type = inVendor($this->vendor, fn () => ServiceType::query()->firstOrFail());

    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($type));
    $this->ticket = inVendor($this->vendor, fn () => Ticket::query()->sole());
    $this->token = TicketLinks::token($this->ticket, TicketLinks::TRACK);
    auth()->logout();
});

function quote(): void
{
    advance(test()->vendor, test()->ticket, TicketStatus::Approval, test()->admin);
    auth()->logout();
}

it('shows notes marked for the customer and keeps internal ones off the status page', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.note', $this->ticket), ['note' => 'Part ordered, arrives Monday', 'is_public' => true])->assertRedirect();
    $this->post(route('vendor.tickets.note', $this->ticket), ['note' => 'Customer was rude'])->assertRedirect();
    auth()->logout();

    $this->get(route('tracking.show', $this->token))
        ->assertInertia(fn (Assert $page): Assert => $page->has('ticket.notes', 1)
            ->where('ticket.notes.0.note', 'Part ordered, arrives Monday'))
        ->assertDontSee('Customer was rude');
});

it('lets the customer approve the estimate, and tells staff', function (): void {
    Notification::fake();
    quote();

    $this->get(route('tracking.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('ticket.can_decide', true));

    $this->post(route('tracking.decision', $this->token), ['decision' => 'approved'])->assertRedirect();

    $ticket = inVendor($this->vendor, fn () => $this->ticket->fresh(['events']));
    expect(inVendor($this->vendor, fn () => $ticket->currentApproval()?->channel))->toBe('tracking_link')
        ->and($ticket->status)->toBe(TicketStatus::Approval)
        ->and($ticket->events->firstWhere('type', 'customer_decision')?->data['decision'])->toBe('approved');

    Notification::assertSentTo($this->admin, TicketActivity::class);

    $this->get(route('tracking.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('ticket.can_decide', false)
        ->where('ticket.decision', 'approved'));

    advance($this->vendor, $this->ticket, TicketStatus::Testing, $this->admin);
    auth()->logout();

    $this->get(route('tracking.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('ticket.decision', null));
});

it('records a decline with its reason and refuses a second answer', function (): void {
    quote();
    $url = route('tracking.decision', $this->token);

    $this->post($url, ['decision' => 'rejected', 'reason' => 'Too expensive'])->assertSessionHasNoErrors();
    $this->post($url, ['decision' => 'approved'])->assertConflict();

    expect(inVendor($this->vendor, fn () => $this->ticket->currentApproval()?->decision))->toBe('rejected');
});

it('refuses a decision before the estimate exists', function (): void {
    $this->post(route('tracking.decision', $this->token), ['decision' => 'approved'])->assertConflict();
});

it('takes one call-back request per ticket and lets staff mark it done', function (): void {
    $url = route('tracking.callback', $this->token);

    $this->post($url, ['note' => 'After 5pm please'])->assertRedirect();
    $this->post($url, ['note' => 'Again'])->assertRedirect();

    $callback = inVendor($this->vendor, fn () => CallbackRequest::query()->sole());
    expect($callback->note)->toBe('After 5pm please');

    $this->get(route('tracking.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('ticket.callback_pending', true));

    $this->actingAs($this->admin)->get(route('vendor.callbacks.index'))
        ->assertInertia(fn (Assert $page): Assert => $page->component('vendor/callbacks/index')
            ->has('open', 1)
            ->where('open.0.ticket.number', $this->ticket->number));

    $this->post(route('vendor.callbacks.done', $callback))->assertRedirect();

    expect(inVendor($this->vendor, fn () => $callback->fresh()->handled_by))->toBe($this->admin->id);

    $this->get(route('vendor.callbacks.index'))->assertInertia(fn (Assert $page): Assert => $page->has('open', 0)->has('recent', 1));
});

it('keeps another vendor\'s call-backs out of reach', function (): void {
    $this->post(route('tracking.callback', $this->token));
    $callback = inVendor($this->vendor, fn () => CallbackRequest::query()->sole());

    $otherAdmin = vendorUser(Vendor::factory()->create(), ProjectRole::VendorAdmin);

    $this->actingAs($otherAdmin)->get(route('vendor.callbacks.index'))->assertInertia(fn (Assert $page): Assert => $page->has('open', 0));
    $this->post(route('vendor.callbacks.done', $callback))->assertNotFound();
});

it('refuses a call-back request on a closed ticket', function (): void {
    inVendor($this->vendor, fn () => App\Support\Tickets\TicketWorkflow::move($this->ticket, TicketStatus::Cancelled, $this->admin, ['note' => 'Gone']));
    auth()->logout();

    $this->post(route('tracking.callback', $this->token))->assertConflict();
});
