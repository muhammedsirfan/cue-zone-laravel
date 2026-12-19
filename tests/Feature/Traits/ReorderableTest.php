<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Models\OrderedItem;
use Tests\Fixtures\Models\UnguardedItem;

it('appends a new row to the end of the table', function (): void {
    OrderedItem::query()->create(['name' => 'first']);

    $second = OrderedItem::query()->create(['name' => 'second']);

    expect($second->fresh()->position)->toBe(2);
});

it('does not reuse the position of a soft-deleted row', function (): void {
    OrderedItem::query()->create(['name' => 'trashed'])->delete();

    $fresh = OrderedItem::query()->create(['name' => 'fresh']);

    expect($fresh->fresh()->position)->toBe(2);
});

it('gives the first id the largest slot when descending', function (): void {
    $a = OrderedItem::query()->create(['name' => 'a']);
    $b = OrderedItem::query()->create(['name' => 'b']);
    $c = OrderedItem::query()->create(['name' => 'c']);

    OrderedItem::applyOrder([$c->uuid, $a->uuid, $b->uuid], descending: true);

    expect($c->fresh()->position)->toBe(3)
        ->and($a->fresh()->position)->toBe(2)
        ->and($b->fresh()->position)->toBe(1);
});

it('reorders a subset without disturbing rows outside it', function (): void {
    $p1 = OrderedItem::query()->create(['name' => 'p1']);
    $p2 = OrderedItem::query()->create(['name' => 'p2']);
    $p3 = OrderedItem::query()->create(['name' => 'p3']);
    $p4 = OrderedItem::query()->create(['name' => 'p4']);
    $p5 = OrderedItem::query()->create(['name' => 'p5']);

    OrderedItem::applyOrder([$p5->uuid, $p3->uuid]);

    expect($p5->fresh()->position)->toBe(3)
        ->and($p3->fresh()->position)->toBe(5);

    expect($p1->fresh()->position)->toBe(1)
        ->and($p2->fresh()->position)->toBe(2)
        ->and($p4->fresh()->position)->toBe(4);
});

it('heals duplicate positions on the first reorder', function (): void {
    $a = OrderedItem::query()->create(['name' => 'a']);
    $b = OrderedItem::query()->create(['name' => 'b']);
    $c = OrderedItem::query()->create(['name' => 'c']);

    // An import writes rows past the model, so every row keeps the column
    // default and the whole page shares one slot.
    DB::table('ordered_items')->update(['position' => 0]);

    OrderedItem::applyOrder([$c->uuid, $a->uuid, $b->uuid]);

    expect($c->fresh()->position)->toBe(1)
        ->and($a->fresh()->position)->toBe(2)
        ->and($b->fresh()->position)->toBe(3);
});

it('keeps rows outside the reorder in order while healing', function (): void {
    $kept1 = OrderedItem::query()->create(['name' => 'kept1']);
    $kept2 = OrderedItem::query()->create(['name' => 'kept2']);
    $a = OrderedItem::query()->create(['name' => 'a']);
    $b = OrderedItem::query()->create(['name' => 'b']);

    DB::table('ordered_items')->whereIn('uuid', [$a->uuid, $b->uuid])->update(['position' => 0]);

    OrderedItem::applyOrder([$a->uuid, $b->uuid]);

    expect($a->fresh()->position)->toBe(1)
        ->and($b->fresh()->position)->toBe(2);

    expect($kept1->fresh()->position)->toBe(3)
        ->and($kept2->fresh()->position)->toBe(4);
});

it('ignores an id the table no longer holds', function (): void {
    $p1 = OrderedItem::query()->create(['name' => 'p1']);
    $p2 = OrderedItem::query()->create(['name' => 'p2']);

    OrderedItem::applyOrder([Str::uuid()->toString(), $p1->uuid, $p2->uuid], descending: true);

    expect($p1->fresh()->position)->toBe(2)
        ->and($p2->fresh()->position)->toBe(1);
});

it('leaves a model with no fillable list unguarded', function (): void {
    $item = UnguardedItem::query()->create(['name' => 'kept', 'position' => 5]);

    expect($item->fresh()->name)->toBe('kept')
        ->and($item->fresh()->position)->toBe(5);
});
