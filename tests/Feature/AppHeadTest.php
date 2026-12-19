<?php

declare(strict_types=1);

/**
 * Crawlers for link previews run no JavaScript, so the tags must be in the
 * server-rendered HTML.
 */
function metaContent(string $html, string $attribute, string $key): ?string
{
    $pattern = '/<meta\s+'.$attribute.'="'.preg_quote($key, '/').'"\s+content="([^"]*)"/';

    return preg_match($pattern, $html, $matches) === 1 ? html_entity_decode($matches[1]) : null;
}

test('the login page renders link-preview meta tags and a single title', function (): void {
    $html = $this->get('/login')->assertOk()->getContent();

    expect(metaContent($html, 'name', 'description'))->toBe(config('app.description'))
        ->and(metaContent($html, 'property', 'og:type'))->toBe('website')
        ->and(metaContent($html, 'property', 'og:title'))->toBe(config('app.name'))
        ->and(metaContent($html, 'property', 'og:description'))->toBe(config('app.description'))
        ->and(metaContent($html, 'property', 'og:site_name'))->toBe(config('app.name'))
        ->and(metaContent($html, 'property', 'og:url'))->toEndWith('/login')
        ->and(metaContent($html, 'property', 'og:image'))->toBe(asset('icons/icon-512.png'))
        ->and(metaContent($html, 'name', 'twitter:card'))->toBe('summary')
        ->and(mb_substr_count($html, '<title'))->toBe(1);
});
