<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Models\TemporaryFile;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Tickets\TicketPhotos;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $this->technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $this->ticket = inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $this->technician->id]));
});

function stagedPhoto(User $owner): string
{
    $token = Str::uuid()->toString();
    Storage::disk('local')->putFileAs("uploads/tmp/{$token}", UploadedFile::fake()->image('item.jpg', 400, 300), 'item.jpg');
    TemporaryFile::query()->create(['user_id' => $owner->id, 'folder' => $token, 'filename' => 'item.jpg']);

    return $token;
}

it('lets a technician add a photo that everyone on the ticket can see', function (): void {
    $this->actingAs($this->technician)
        ->post(route('vendor.tickets.photos.store', $this->ticket), ['kind' => 'repair', 'photos' => [stagedPhoto($this->technician)]])
        ->assertSessionHasNoErrors();

    $photo = inVendor($this->vendor, fn () => $this->ticket->photos()->sole());

    expect($photo->path)->toStartWith('local:');

    // Not the uploader, but allowed to see the ticket.
    $this->actingAs($this->admin)->get(route('vendor.tickets.photos.show', [$this->ticket, $photo]))->assertOk();
    $this->get(route('vendor.tickets.show', $this->ticket))
        ->assertInertia(fn (Assert $page): Assert => $page->has('photos', 1)->where('photos.0.kind', 'Repair'));
});

it('keeps photos from staff without the ticket and from other shops', function (): void {
    inVendor($this->vendor, fn () => TicketPhotos::add($this->ticket, App\Enums\PhotoKind::Intake, [stagedPhoto($this->admin)], $this->admin));
    $photo = inVendor($this->vendor, fn () => $this->ticket->photos()->sole());
    $other = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $foreign = vendorUser(Vendor::factory()->create(), ProjectRole::VendorAdmin);

    $this->actingAs($other)->get(route('vendor.tickets.photos.show', [$this->ticket, $photo]))->assertForbidden();
    $this->actingAs($foreign)->get(route('vendor.tickets.photos.show', [$this->ticket, $photo]))->assertNotFound();
});

it('hides a removed photo without deleting it, and only the desk may remove', function (): void {
    inVendor($this->vendor, fn () => TicketPhotos::add($this->ticket, App\Enums\PhotoKind::Intake, [stagedPhoto($this->admin)], $this->admin));
    $photo = inVendor($this->vendor, fn () => $this->ticket->photos()->sole());
    $url = route('vendor.tickets.photos.destroy', [$this->ticket, $photo]);

    $this->actingAs($this->technician)->delete($url)->assertForbidden();
    $this->actingAs($this->admin)->delete($url)->assertSessionHasNoErrors();
    $this->get(route('vendor.tickets.photos.show', [$this->ticket, $photo]))->assertNotFound();

    expect(inVendor($this->vendor, fn () => $photo->fresh()->removed_by))->toBe($this->admin->id)
        ->and(Storage::disk('local')->exists(Str::after($photo->path, ':')))->toBeTrue();
});

it('stops at the photo limit and refuses someone else\'s upload', function (): void {
    $this->actingAs($this->admin)
        ->post(route('vendor.tickets.photos.store', $this->ticket), ['kind' => 'intake', 'photos' => [stagedPhoto($this->technician)]])
        ->assertSessionHasErrors('photos');

    inVendor($this->vendor, function (): void {
        foreach (range(1, TicketPhotos::LIMIT) as $number) {
            $this->ticket->photos()->create(['kind' => 'other', 'path' => "local:uploads/image/{$number}/x.jpg"]);
        }
    });

    $this->post(route('vendor.tickets.photos.store', $this->ticket), ['kind' => 'intake', 'photos' => [stagedPhoto($this->admin)]])
        ->assertSessionHasErrors('photos');
});
