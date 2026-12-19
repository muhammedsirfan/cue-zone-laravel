<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Models\CallbackRequest;
use App\Models\ServiceTemplate;
use App\Models\Ticket;
use App\Models\Vendor;
use App\Notifications\TicketActivity;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $template = inVendor($this->vendor, fn () => ServiceTemplate::query()->firstOrFail());

    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($template));
    $this->ticket = inVendor($this->vendor, fn () => Ticket::query()->with('device')->sole());
    $this->token = $this->ticket->device->qr_token;
    auth()->logout();
});

function verifyCustomer(): void
{
    test()->post(route('qr.verify', test()->token), ['phone' => '050 123 4567'])->assertRedirect();
}

function quote(): void
{
    advance(test()->vendor, test()->ticket, TicketStatus::Approval, test()->admin);
    auth()->logout();
}

it('shows notes marked for the customer and keeps internal ones off the status page', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.note', $this->ticket), ['note' => 'Part ordered, arrives Monday', 'is_public' => true])->assertRedirect();
    $this->post(route('vendor.tickets.note', $this->ticket), ['note' => 'Customer was rude'])->assertRedirect();
    auth()->logout();

    verifyCustomer();

    $this->get(route('qr.show', $this->token))
        ->assertInertia(fn (Assert $page): Assert => $page->has('visits.0.notes', 1)
            ->where('visits.0.notes.0.note', 'Part ordered, arrives Monday'))
        ->assertDontSee('Customer was rude');
});

it('lets the verified customer approve the estimate, and tells staff', function (): void {
    Notification::fake();
    quote();
    verifyCustomer();

    $this->get(route('qr.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('visits.0.can_decide', true));

    $this->post(route('qr.decision', ['token' => $this->token, 'number' => $this->ticket->number]), ['decision' => 'approved'])->assertRedirect();

    $ticket = inVendor($this->vendor, fn () => $this->ticket->fresh(['events']));
    expect(inVendor($this->vendor, fn () => $ticket->currentApproval()?->channel))->toBe('tracking_link')
        ->and($ticket->status)->toBe(TicketStatus::Approval)
        ->and($ticket->events->firstWhere('type', 'customer_decision')?->data['decision'])->toBe('approved');

    Notification::assertSentTo($this->admin, TicketActivity::class);

    $this->get(route('qr.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('visits.0.can_decide', false)
        ->where('visits.0.decision', 'approved'));

    advance($this->vendor, $this->ticket, TicketStatus::Testing, $this->admin);
    auth()->logout();

    $this->get(route('qr.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('visits.0.decision', null));
});

it('records a decline with its reason and refuses a second answer', function (): void {
    quote();
    verifyCustomer();
    $url = route('qr.decision', ['token' => $this->token, 'number' => $this->ticket->number]);

    $this->post($url, ['decision' => 'rejected', 'reason' => 'Too expensive'])->assertSessionHasNoErrors();
    $this->post($url, ['decision' => 'approved'])->assertConflict();

    expect(inVendor($this->vendor, fn () => $this->ticket->currentApproval()?->decision))->toBe('rejected');
});

it('refuses a decision before the estimate exists or without the phone check', function (): void {
    $url = route('qr.decision', ['token' => $this->token, 'number' => $this->ticket->number]);

    $this->post($url, ['decision' => 'approved'])->assertForbidden();

    verifyCustomer();
    $this->post($url, ['decision' => 'approved'])->assertConflict();
});

it('takes one call-back request per ticket and lets staff mark it done', function (): void {
    verifyCustomer();
    $url = route('qr.callback', ['token' => $this->token, 'number' => $this->ticket->number]);

    $this->post($url, ['note' => 'After 5pm please'])->assertRedirect();
    $this->post($url, ['note' => 'Again'])->assertRedirect();

    $callback = inVendor($this->vendor, fn () => CallbackRequest::query()->sole());
    expect($callback->note)->toBe('After 5pm please');

    $this->get(route('qr.show', $this->token))->assertInertia(fn (Assert $page): Assert => $page->where('visits.0.callback_pending', true));

    $this->actingAs($this->admin)->get(route('vendor.callbacks.index'))
        ->assertInertia(fn (Assert $page): Assert => $page->component('vendor/callbacks/index')
            ->has('open', 1)
            ->where('open.0.ticket.number', $this->ticket->number));

    $this->post(route('vendor.callbacks.done', $callback))->assertRedirect();

    expect(inVendor($this->vendor, fn () => $callback->fresh()->handled_by))->toBe($this->admin->id);

    $this->get(route('vendor.callbacks.index'))->assertInertia(fn (Assert $page): Assert => $page->has('open', 0)->has('recent', 1));
});

it('keeps another vendor\'s call-backs out of reach', function (): void {
    verifyCustomer();
    $this->post(route('qr.callback', ['token' => $this->token, 'number' => $this->ticket->number]));
    $callback = inVendor($this->vendor, fn () => CallbackRequest::query()->sole());

    $otherAdmin = vendorUser(Vendor::factory()->create(), ProjectRole::VendorAdmin);

    $this->actingAs($otherAdmin)->get(route('vendor.callbacks.index'))->assertInertia(fn (Assert $page): Assert => $page->has('open', 0));
    $this->post(route('vendor.callbacks.done', $callback))->assertNotFound();
});

it('answers not found for a ticket number that is not on this device', function (): void {
    verifyCustomer();

    $this->post(route('qr.callback', ['token' => $this->token, 'number' => 'TKT-999999']))->assertNotFound();
});
