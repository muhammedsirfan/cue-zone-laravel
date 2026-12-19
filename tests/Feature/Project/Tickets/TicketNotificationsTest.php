<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Jobs\NotifyCustomerOfTicket;
use App\Models\Plan;
use App\Models\ServiceTemplate;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\UserNotificationPreference;
use App\Models\Vendor;
use App\Notifications\CustomerTicketUpdate;
use App\Notifications\TicketActivity;
use App\Support\Tickets\TicketWorkflow;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $this->technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $this->template = inVendor($this->vendor, fn () => ServiceTemplate::query()->firstOrFail());
    Notification::fake();
});

function raised(object $test, array $overrides = []): Ticket
{
    $test->actingAs($test->admin)->post(route('vendor.tickets.store'), intake($test->template, $overrides))->assertSessionHasNoErrors();

    return inVendor($test->vendor, fn () => Ticket::query()->latest('id')->firstOrFail());
}

it('emails and rings the technician a ticket is assigned to, not the person assigning', function (): void {
    $ticket = raised($this, ['assigned_to' => $this->technician->uuid]);

    Notification::assertSentTo($this->technician, TicketActivity::class, fn (TicketActivity $notification, array $channels): bool => $notification->ticket['number'] === $ticket->number
        && in_array('mail', $channels, true)
        && in_array('database', $channels, true));
    Notification::assertNotSentTo($this->admin, TicketActivity::class);
});

it('tells the assignee and the Vendor Admin about a status change, by email only when it matters', function (): void {
    $ticket = raised($this, ['assigned_to' => $this->technician->uuid]);
    Notification::fake();

    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::Diagnosed, $this->technician, ['diagnosis' => 'Bad panel', 'estimated_cost' => '300']));

    Notification::assertSentTo($this->admin, TicketActivity::class, fn (TicketActivity $notification, array $channels): bool => in_array('mail', $channels, true));
    Notification::assertNotSentTo($this->technician, TicketActivity::class);

    Notification::fake();
    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::InRepair, $this->technician));

    Notification::assertSentTo($this->admin, TicketActivity::class, fn (TicketActivity $notification, array $channels): bool => ! in_array('mail', $channels, true) && in_array('database', $channels, true));
});

it('emails a move back, with the reason', function (): void {
    $ticket = raised($this, ['assigned_to' => $this->technician->uuid]);
    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::Diagnosed, $this->admin, ['diagnosis' => 'Bad panel', 'estimated_cost' => '300']));
    Notification::fake();

    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::Received, $this->admin, ['note' => 'Wrong ticket']));

    Notification::assertSentTo($this->technician, TicketActivity::class, fn (TicketActivity $notification, array $channels): bool => in_array('mail', $channels, true)
        && str_contains($notification->ticket['body'], 'moved back to Received')
        && str_contains($notification->ticket['body'], 'Wrong ticket'));
});

it('skips the email for someone who turned ticket emails off, but keeps the bell', function (): void {
    UserNotificationPreference::query()->create([
        'user_id' => $this->technician->id,
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Account->value,
        'opted_out_at' => now(),
    ]);

    raised($this, ['assigned_to' => $this->technician->uuid]);

    Notification::assertSentTo($this->technician, TicketActivity::class, fn (TicketActivity $notification, array $channels): bool => $channels === ['database', App\Support\Notifications\Channels\InboxBroadcastChannel::class]);
});

it('messages the customer at the steps they care about, by SMS only on a plan with SMS', function (): void {
    Queue::fake();
    $plan = Plan::factory()->create(['features' => ['sms']]);
    Subscription::factory()->for($this->vendor)->create(['plan_id' => $plan->id]);
    $ticket = raised($this, ['customer' => ['name' => 'Ravi', 'phone' => '+971501234567', 'email' => 'ravi@example.test']]);

    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::Diagnosed, $this->admin, ['diagnosis' => 'Bad panel', 'estimated_cost' => '300']));
    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::InRepair, $this->admin));

    Queue::assertPushed(NotifyCustomerOfTicket::class, 1);
    Queue::assertPushed(NotifyCustomerOfTicket::class, fn (NotifyCustomerOfTicket $job): bool => $job->message['phone'] === '+971501234567'
        && $job->message['email'] === 'ravi@example.test'
        && str_contains(NotifyCustomerOfTicket::text($job->message), 'Estimated cost: AED 300.00'));
});

it('sends nothing to a customer with no email when the plan has no SMS', function (): void {
    Queue::fake();
    $ticket = raised($this);

    inVendor($this->vendor, fn (): Ticket => TicketWorkflow::move($ticket, TicketStatus::Ready, $this->admin, ['final_amount' => '200']));

    Queue::assertNotPushed(NotifyCustomerOfTicket::class);
});

it('emails the customer in Arabic when that is their language', function (): void {
    $job = new NotifyCustomerOfTicket([
        'locale' => 'ar', 'status' => 'ready', 'phone' => null, 'email' => 'ravi@example.test',
        'shop' => 'Fix It', 'number' => 'TKT-000001', 'device' => 'Dell', 'amount' => 'AED 200.00', 'link' => 'https://example.test/q/x',
    ]);

    $job->handle(app(App\Support\Sms\SmsGate::class));

    Notification::assertSentOnDemand(CustomerTicketUpdate::class, fn (CustomerTicketUpdate $notification): bool => str_contains($notification->text, 'جاهز للاستلام'));
});
