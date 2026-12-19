<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\SavedTableView;

const CONTROL_SLOTS = ['data-table-toolbar', 'data-table-pagination', 'page-header', 'form-actions', 'data-table-views'];

const MEASURE_CONTROLS = <<<'JS_WRAP'
(() => {
  const slots = ['data-table-toolbar', 'data-table-pagination', 'page-header', 'form-actions', 'data-table-views'];
  const controls = 'button, a[data-slot="button"], input, [role="combobox"], [role="tab"]';
  const out = {};
  for (const slot of slots) {
    out[slot] = [];
    for (const root of document.querySelectorAll(`[data-slot="${slot}"]`)) {
      for (const el of root.querySelectorAll(controls)) {
        if (el.closest('[aria-hidden="true"]') || ['hidden', 'checkbox', 'radio'].includes(el.type)) continue;
        const r = el.getBoundingClientRect();
        if (r.width === 0 || r.height === 0 || getComputedStyle(el).visibility === 'hidden') continue;
        const text = el.textContent.trim();
        out[slot].push({
          name: (el.getAttribute('aria-label') || text || el.placeholder || el.tagName).slice(0, 24),
          w: Math.round(r.width * 10) / 10,
          h: Math.round(r.height * 10) / 10,
          cy: r.top + r.height / 2,
          iconOnly: el.tagName !== 'INPUT' && text === '',
        });
      }
    }
  }
  return JSON.stringify({
    out,
    coarse: matchMedia('(pointer: coarse)').matches,
    fits: document.documentElement.scrollWidth <= window.innerWidth,
  });
})()
JS_WRAP;

const TOUCH_MINIMUM = 44;
const TOLERANCE = 0.5;

dataset('control size viewports', [
    'phone' => [390, 844, true],
    'tablet' => [820, 1180, true],
    'desktop' => [1440, 900, false],
]);

/**
 * Groups controls into visual rows: neighbours whose vertical centres sit
 * within 10 px share a row, so a flex-wrapped toolbar is judged line by line.
 *
 * @param  list<array{name: string, h: float, cy: float}>  $controls
 * @return list<list<array{name: string, h: float, cy: float}>>
 */
function controlRows(array $controls): array
{
    usort($controls, fn (array $a, array $b): int => $a['cy'] <=> $b['cy']);

    $rows = [];

    foreach ($controls as $control) {
        $last = array_key_last($rows);

        if ($last !== null && abs($rows[$last][0]['cy'] - $control['cy']) <= 10) {
            $rows[$last][] = $control;
        } else {
            $rows[] = [$control];
        }
    }

    return $rows;
}

/** @return list<string> */
function controlSizeViolations(string $path, array $measured, bool $touch): array
{
    $violations = [];

    foreach (CONTROL_SLOTS as $slot) {
        $controls = $measured['out'][$slot];

        if ($controls === []) {
            continue;
        }

        foreach ($controls as $control) {
            if ($touch && $control['h'] < TOUCH_MINIMUM - TOLERANCE) {
                $violations[] = "{$path} {$slot}: {$control['name']} is {$control['h']} tall, touch needs ".TOUCH_MINIMUM;
            }

            if ($touch && $control['iconOnly'] && $control['w'] < TOUCH_MINIMUM - TOLERANCE) {
                $violations[] = "{$path} {$slot}: {$control['name']} is {$control['w']} wide, icon-only touch needs ".TOUCH_MINIMUM;
            }
        }

        foreach (controlRows($controls) as $row) {
            $heights = array_unique(array_map(fn (array $control): int => (int) round($control['h']), $row));

            if (count($heights) > 1) {
                $violations[] = "{$path} {$slot}: one row mixes heights ".implode(
                    ', ',
                    array_map(fn (array $control): string => "{$control['name']}={$control['h']}", $row)
                );
            }
        }

        if (! $touch) {
            $all = array_unique(array_map(fn (array $control): int => (int) round($control['h']), $controls));

            if ($slot === 'data-table-toolbar' && count($all) > 1) {
                $violations[] = "{$path} {$slot}: desktop controls differ in height ".implode(
                    ', ',
                    array_map(fn (array $control): string => "{$control['name']}={$control['h']}", $controls)
                );
            }
        }
    }

    return $violations;
}

it('gives every chrome control one size on each viewport', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());

    $product = Product::factory()->count(30)->create()->first();

    $options = [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ];

    $violations = [];

    foreach ([
        '/admin/products' => 'data-table-toolbar',
        '/admin/users' => 'data-table-toolbar',
        "/admin/products/{$product->uuid}/edit" => 'form-actions',
    ] as $path => $scope) {
        $page = visit($path, $options)->assertVisible("[data-slot=\"{$scope}\"]");

        $measured = json_decode((string) $page->script(MEASURE_CONTROLS), true, flags: JSON_THROW_ON_ERROR);

        expect($measured['coarse'])->toBe($touch, "{$path} pointer emulation");
        expect($measured['out'][$scope])->not->toBeEmpty("{$path} has no controls in {$scope}");

        if (! $measured['fits']) {
            $violations[] = "{$path} overflows horizontally";
        }

        array_push($violations, ...controlSizeViolations($path, $measured, $touch));
    }

    expect($violations)->toBe([]);
})->with('control size viewports')->group('browser', 'demo');

it('gives every filter chip remove button a touch hit area and one row height', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(3)->create();

    $page = visit('/admin/products?filter[status]=1&filter[search]=a', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertVisible('[data-slot="data-table-filter-chips"]');

    $measured = json_decode((string) $page->script(<<<'JS_WRAP'
        (async () => {
            // Let the toolbar and chip row settle after the deferred table lands.
            await new Promise((resolve) => setTimeout(resolve, 500));
            const row = document.querySelector('[data-slot="data-table-filter-chips"]');
            const items = [...row.querySelectorAll('[data-slot="badge"], :scope > button')];
            const removers = [...row.querySelectorAll('button[aria-label^="Remove filter"]')];
            const hits = removers.map((button) => {
                const r = button.getBoundingClientRect();
                const cx = r.left + r.width / 2;
                const cy = r.top + r.height / 2;
                const pointsHit = [[cx, cy - 20], [cx, cy + 20], [cx - 20, cy]]
                    .every(([x, y]) => document.elementFromPoint(x, y)?.closest('button') === button);
                return { name: button.getAttribute('aria-label'), pointsHit };
            });
            return JSON.stringify({
                chips: items.length,
                removers: removers.length,
                hits,
                heights: [...new Set(items.map((el) => Math.round(el.getBoundingClientRect().height)))],
                scrollsVertically: row.scrollHeight > row.clientHeight + 1,
                fits: document.documentElement.scrollWidth <= window.innerWidth,
            });
        })()
        JS_WRAP), true, flags: JSON_THROW_ON_ERROR);

    expect($measured['removers'])->toBe(2)
        ->and($measured['heights'])->toHaveCount(1, 'chip row mixes heights')
        ->and($measured['scrollsVertically'])->toBeFalse()
        ->and($measured['fits'])->toBeTrue();

    if ($touch) {
        foreach ($measured['hits'] as $hit) {
            expect($hit['pointsHit'])->toBeTrue("{$hit['name']} lacks a 44px hit area");
        }
    }
})->with('control size viewports')->group('browser', 'demo');

it('gives the empty state Reset filters button a touch-size box', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(3)->create();

    $page = visit('/admin/products?filter[search]=zzzz-no-match', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertSee('No products match these filters');

    $box = json_decode((string) $page->script(<<<'JS_WRAP'
        (() => {
            const button = [...document.querySelectorAll('[data-slot="data-table-empty"] button')]
                .find((el) => el.textContent.trim() === 'Reset filters');
            const r = button.getBoundingClientRect();
            return JSON.stringify({ h: r.height, w: r.width });
        })()
        JS_WRAP), true, flags: JSON_THROW_ON_ERROR);

    if ($touch) {
        expect($box['h'])->toBeGreaterThanOrEqual(TOUCH_MINIMUM - TOLERANCE);
    }

    expect($box['w'])->toBeGreaterThan(0);
})->with('control size viewports')->group('browser', 'demo');

it('gives every control in the open phone filter sheet a touch-size box', function (): void {
    signInBrowser(browserAdmin());
    // The filters below must match, or there is no card for the script to wait for.
    Product::factory()->count(3)->create(['litres' => 3]);

    $page = visit('/admin/products?filter[status]=1&filter[litres]=1,5', [
        'viewport' => ['width' => 390, 'height' => 844],
        'hasTouch' => true,
        'isMobile' => true,
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $measured = json_decode((string) $page->script(<<<'JS_WRAP'
        (async () => {
            const until = async (test) => {
                for (let tries = 0; tries < 60 && !test(); tries++) {
                    await new Promise((resolve) => setTimeout(resolve, 100));
                }
            };
            await until(() => document.querySelector('article'));
            [...document.querySelectorAll('[data-slot="data-table-toolbar"] button')]
                .find((el) => el.textContent.trim().startsWith('Filters')).click();
            await until(() => document.querySelector('[role="dialog"] [role="checkbox"]'));
            const dialog = document.querySelector('[role="dialog"]');
            const controls = [...dialog.querySelectorAll('button, input:not([type="range"]):not([type="checkbox"]), label:has([role="checkbox"])')]
                .filter((el) => el.getBoundingClientRect().width > 0)
                .map((el) => {
                    const r = el.getBoundingClientRect();
                    const text = el.textContent.trim();
                    return {
                        name: (el.getAttribute('aria-label') || text || el.placeholder || el.tagName).slice(0, 24),
                        w: Math.round(r.width * 10) / 10,
                        h: Math.round(r.height * 10) / 10,
                        cy: r.top + r.height / 2,
                        iconOnly: el.tagName === 'BUTTON' && text === '',
                    };
                });
            const footer = dialog.querySelector('[data-slot="sheet-footer"]');
            return JSON.stringify({
                controls,
                footerHeights: [...footer.querySelectorAll('button')].map((el) => Math.round(el.getBoundingClientRect().height)),
                fits: document.documentElement.scrollWidth <= window.innerWidth,
            });
        })()
        JS_WRAP), true, flags: JSON_THROW_ON_ERROR);

    expect($measured['controls'])->not->toBeEmpty()
        ->and($measured['fits'])->toBeTrue()
        ->and(array_unique($measured['footerHeights']))->toHaveCount(1, 'Reset and Apply differ in height');

    foreach ($measured['controls'] as $control) {
        expect($control['h'])->toBeGreaterThanOrEqual(TOUCH_MINIMUM - TOLERANCE, "{$control['name']} is {$control['h']} tall");

        if ($control['iconOnly']) {
            expect($control['w'])->toBeGreaterThanOrEqual(TOUCH_MINIMUM - TOLERANCE, "{$control['name']} is {$control['w']} wide");
        }
    }
})->group('browser', 'demo');

it('gives the Views button, its list and the save sheet touch-size controls', function (int $width, int $height, bool $touch): void {
    $user = browserAdmin();
    signInBrowser($user);
    Product::factory()->count(3)->create();
    SavedTableView::factory()->create(['user_id' => $user->id, 'panel' => 'admin', 'table_key' => 'products', 'name' => 'Mine']);
    SavedTableView::factory()->shared()->create(['user_id' => browserAdmin()->id, 'panel' => 'admin', 'table_key' => 'products', 'name' => 'Theirs']);

    $page = visit('/admin/products', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $measured = json_decode((string) $page->script(<<<'JS_WRAP'
        (async () => {
            const until = async (test) => {
                for (let tries = 0; tries < 40 && !test(); tries++) {
                    await new Promise((resolve) => setTimeout(resolve, 100));
                }
            };
            const size = (el) => {
                const r = el.getBoundingClientRect();
                const text = el.textContent.trim();
                return {
                    name: (el.getAttribute('aria-label') || text || el.tagName).slice(0, 28),
                    w: Math.round(r.width * 10) / 10,
                    h: Math.round(r.height * 10) / 10,
                    iconOnly: text === '',
                };
            };
            const trigger = () => document.querySelector('[data-slot="data-table-views"] button');
            await until(trigger);
            const button = size(trigger());
            trigger().click();
            await until(() => document.querySelector('[data-slot="popover-content"] button'));
            const list = [...document.querySelectorAll('[data-slot="popover-content"] button')]
                .filter((el) => el.getBoundingClientRect().width > 0).map(size);
            [...document.querySelectorAll('[data-slot="popover-content"] button')]
                .find((el) => el.textContent.trim() === 'Save current view…').click();
            await until(() => document.querySelector('[data-slot="sheet-content"] #name'));
            const sheet = [...document.querySelectorAll('[data-slot="sheet-content"] button, [data-slot="sheet-content"] [data-slot="input-group"]')]
                .filter((el) => el.getBoundingClientRect().width > 0).map(size);
            return JSON.stringify({ button, list, sheet, fits: document.documentElement.scrollWidth <= window.innerWidth });
        })()
        JS_WRAP), true, flags: JSON_THROW_ON_ERROR);

    expect($measured['fits'])->toBeTrue()
        ->and($measured['list'])->not->toBeEmpty()
        ->and($measured['sheet'])->not->toBeEmpty();

    foreach (['button' => [$measured['button']], 'list' => $measured['list'], 'sheet' => $measured['sheet']] as $where => $controls) {
        foreach ($controls as $control) {
            if (! $touch) {
                continue;
            }

            expect($control['h'])->toBeGreaterThanOrEqual(TOUCH_MINIMUM - TOLERANCE, "{$where}: {$control['name']} is {$control['h']} tall");

            if ($control['iconOnly']) {
                expect($control['w'])->toBeGreaterThanOrEqual(TOUCH_MINIMUM - TOLERANCE, "{$where}: {$control['name']} is {$control['w']} wide");
            }
        }
    }
})->with('control size viewports')->group('browser', 'demo');

const MEASURE_FIRST_ROW = <<<'JS_WRAP'
(async () => {
  const rowOf = () => document.querySelector('tbody tr[data-slot="table-row"]') ?? document.querySelector('ul article');
  for (let tries = 0; tries < 60 && !rowOf(); tries++) {
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  await new Promise((resolve) => setTimeout(resolve, 300));
  const row = rowOf();
  const actions = row.matches('tr')
    ? [...row.querySelectorAll('td:last-child button')]
    : [...row.querySelectorAll('button[aria-label^="Actions for"]')];
  const hittable = (button) => {
    const r = button.getBoundingClientRect();
    const cx = r.left + r.width / 2;
    const cy = r.top + r.height / 2;
    return [[cx, cy - 20], [cx, cy + 20], [cx - 20, cy], [cx + 20, cy]]
      .every(([x, y]) => document.elementFromPoint(x, y)?.closest('button') === button);
  };
  return JSON.stringify({
    rowHeight: row.getBoundingClientRect().height,
    density: document.querySelector('tbody[data-density], ul[data-density]')?.dataset.density ?? null,
    densityNodes: [...document.querySelectorAll('[data-density]')]
      .filter((el) => el.closest('[data-slot="data-table-toolbar"], [data-slot="data-table-pagination"]')).length,
    actions: actions.length,
    actionHit: actions.every(hittable),
  });
})()
JS_WRAP;

it('keeps chrome at touch size and row actions hittable in compact density', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(30)->create();

    $page = visit('/admin/products', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $comfortable = json_decode((string) $page->script(MEASURE_FIRST_ROW), true, flags: JSON_THROW_ON_ERROR);

    // A failed assertion must not leave compact mode behind for later browser tests.
    try {
        $page->script("localStorage.setItem('x:table-density', JSON.stringify('compact'))");
        $page->refresh()->assertVisible('[data-slot="data-table-toolbar"]');

        $compact = json_decode((string) $page->script(MEASURE_FIRST_ROW), true, flags: JSON_THROW_ON_ERROR);
        $measured = json_decode((string) $page->script(MEASURE_CONTROLS), true, flags: JSON_THROW_ON_ERROR);

        expect($comfortable['density'])->toBeNull()
            ->and($compact['density'])->toBe('compact')
            ->and($compact['densityNodes'])->toBe(0, 'toolbar or pagination sits inside data-density')
            ->and($compact['rowHeight'])->toBeLessThan($comfortable['rowHeight'])
            ->and($compact['actions'])->toBeGreaterThan(0)
            ->and($measured['fits'])->toBeTrue();

        expect(controlSizeViolations('/admin/products', $measured, $touch))->toBe([]);

        if ($touch) {
            expect($compact['actionHit'])->toBeTrue('row action button lacks a 44px hit area');
        }
    } finally {
        $page->script('localStorage.clear()');
    }
})->with('control size viewports')->group('browser', 'demo');

it('scrolls tab strips sideways only', function (int $width, int $height, bool $touch): void {
    // A 44px touch tab once overflowed the fixed-height tab list, so the strip scrolled vertically. 1px is sub-pixel rounding.
    signInBrowser(browserAdmin());
    Product::factory()->count(3)->create();

    $options = [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ];

    foreach (['/admin/products' => '[role="tablist"]', '/settings/profile' => 'nav[aria-label="Settings"]'] as $path => $selector) {
        $strips = visit($path, $options)->assertPresent($selector)->script(<<<JS
            [...document.querySelectorAll('{$selector}')]
                .map((el) => el.closest('[class*="overflow-x-auto"]'))
                .filter((el) => el && el.getBoundingClientRect().height > 0)
                .map((el) => ({ overflowY: getComputedStyle(el).overflowY, spare: el.scrollHeight - el.clientHeight }))
            JS);

        if ($path === '/admin/products') {
            expect($strips)->not->toBeEmpty("{$path} has no visible tab strip");
        }

        foreach ($strips as $strip) {
            expect($strip['overflowY'])->toBe('hidden', "{$path} strip can scroll vertically")
                ->and($strip['spare'])->toBeLessThanOrEqual(1, "{$path} strip content is taller than the strip");
        }
    }
})->with('control size viewports')->group('browser', 'demo');

it('centres the page label between prev and next below lg', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(30)->create();

    $offset = visit('/admin/products', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertPresent('[data-slot="data-table-pagination-pages"]')->script(<<<'JS'
        (() => {
            const row = document.querySelector('[data-slot="data-table-pagination-pages"]');
            const label = [...row.children].find((el) => el.tagName !== 'BUTTON');
            const r = row.getBoundingClientRect();
            const l = label.getBoundingClientRect();
            return Math.abs((r.left + r.width / 2) - (l.left + l.width / 2));
        })()
        JS);

    expect($offset)->toBeLessThanOrEqual(2);
})->with([
    'phone' => [390, 844, true],
    'tablet' => [820, 1180, true],
])->group('browser', 'demo');

it('never lets the bulk bar cover a card on a phone', function (): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(30)->create();

    $gaps = visit('/admin/products', [
        'viewport' => ['width' => 390, 'height' => 844],
        'hasTouch' => true,
        'isMobile' => true,
    ])->assertVisible('[data-slot="data-table-toolbar"]')->script(<<<'JS'
        (async () => {
            for (let tries = 0; tries < 50 && !document.querySelector('article'); tries++) {
                await new Promise((resolve) => setTimeout(resolve, 100));
            }
            [...document.querySelectorAll('article [role="checkbox"]')].slice(0, 2).forEach((box) => box.click());
            await new Promise((resolve) => setTimeout(resolve, 600));
            const cards = document.querySelectorAll('article');
            const bar = [...document.querySelectorAll('[role="toolbar"]')].find((el) => el.textContent.includes('Items Selected'));
            const scrollers = [];
            for (let el = cards[0].parentElement; el; el = el.parentElement) {
                if (el.scrollHeight > el.clientHeight && ['auto', 'scroll'].includes(getComputedStyle(el).overflowY)) scrollers.push(el);
            }
            const scrollBottom = Math.min(...scrollers.map((el) => el.getBoundingClientRect().bottom));
            const startOverlap = bar.getBoundingClientRect().top - scrollBottom;
            scrollers.forEach((el) => { el.scrollTop = el.scrollHeight; });
            const last = cards[cards.length - 1].getBoundingClientRect().bottom;
            return { startOverlap, endGap: bar.getBoundingClientRect().top - last };
        })()
        JS);

    expect($gaps['startOverlap'])->toBeGreaterThanOrEqual(0, 'the bar overlaps the scrolling area')
        ->and($gaps['endGap'])->toBeGreaterThanOrEqual(0, 'the bar covers the last card');
})->group('browser', 'demo');
