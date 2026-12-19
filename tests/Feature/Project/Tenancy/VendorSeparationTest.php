<?php

declare(strict_types=1);

use App\Models\Vendor;
use App\Support\Tenancy\VendorContext;
use Tests\Fixtures\Models\VendorNote;

beforeEach(function (): void {
    $this->context = app(VendorContext::class);
    $this->alNoor = Vendor::factory()->create();
    $this->speedy = Vendor::factory()->create();

    $this->context->run($this->alNoor, fn () => VendorNote::query()->create(['body' => 'Al Noor note']));
    $this->context->run($this->speedy, fn () => VendorNote::query()->create(['body' => 'Speedy note']));
});

it('stamps the current vendor on new records', function (): void {
    $note = $this->context->run($this->alNoor, fn () => VendorNote::query()->create(['body' => 'x']));

    expect($note->vendor_id)->toBe($this->alNoor->id);
});

it('refuses to create a vendor record without a vendor context', function (): void {
    VendorNote::query()->create(['body' => 'orphan']);
})->throws(LogicException::class);

it('shows a vendor only its own records', function (): void {
    $bodies = $this->context->run($this->alNoor, fn () => VendorNote::query()->pluck('body')->all());

    expect($bodies)->toBe(['Al Noor note']);
});

it('shows nothing when no vendor is set', function (): void {
    expect(VendorNote::query()->count())->toBe(0);
});

it('refuses to create a record for another vendor', function (): void {
    $this->context->run($this->alNoor, fn () => VendorNote::query()->forceCreate([
        'vendor_id' => $this->speedy->id,
        'body' => 'sneaky',
    ]));
})->throws(LogicException::class, 'another vendor');

it('refuses to move a record to another vendor', function (): void {
    $this->context->run($this->alNoor, function (): void {
        $note = VendorNote::query()->firstOrFail();
        $note->forceFill(['vendor_id' => $this->speedy->id])->save();
    });
})->throws(LogicException::class, 'another vendor');

it('cannot update or delete another vendor\'s rows', function (): void {
    $this->context->run($this->alNoor, function (): void {
        expect(VendorNote::query()->where('vendor_id', $this->speedy->id)->update(['body' => 'changed']))->toBe(0)
            ->and(VendorNote::query()->where('vendor_id', $this->speedy->id)->delete())->toBe(0);
    });

    expect($this->context->run($this->speedy, fn () => VendorNote::query()->value('body')))->toBe('Speedy note');
});

it('sees every vendor only inside an explicit platform block', function (): void {
    expect($this->context->asPlatform(fn () => VendorNote::query()->count()))->toBe(2)
        ->and(VendorNote::query()->count())->toBe(0);
});

it('restores the previous vendor after a nested block', function (): void {
    $this->context->run($this->alNoor, function (): void {
        $this->context->run($this->speedy, fn (): null => null);

        expect(VendorNote::query()->pluck('body')->all())->toBe(['Al Noor note']);
    });
});

it('restores the previous vendor when the block throws', function (): void {
    $this->context->run($this->alNoor, function (): void {
        try {
            $this->context->run($this->speedy, fn (): never => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }

        expect($this->context->id())->toBe($this->alNoor->id);
    });
});
