<?php

declare(strict_types=1);

function logicalClassesSplitVariant(string $token): array
{
    $depth = 0;
    $pos = -1;

    for ($i = mb_strlen($token) - 1; $i >= 0; $i--) {
        $char = $token[$i];

        if ($char === ']') {
            $depth++;
        } elseif ($char === '[') {
            $depth--;
        } elseif ($char === ':' && $depth === 0) {
            $pos = $i;
            break;
        }
    }

    if ($pos === -1) {
        return ['', $token];
    }

    return [mb_substr($token, 0, $pos + 1), mb_substr($token, $pos + 1)];
}

function logicalClassesUtilityIsBanned(string $utility): bool
{
    $patterns = [
        '/^(m|p|scroll-m|scroll-p)[lr]-/',
        '/^(left|right)-/',
        '/^border-[lr](-|$)/',
        '/^rounded-([lr]|[tb][lr])(-|$)/',
        '/^text-(left|right)$/',
        '/^(float|clear)-(left|right)$/',
        '/^origin-((top|bottom)-)?(left|right)$/',
        '/^(slide-in-from|slide-out-to)-(left|right)/',
        '/^bg-(linear|gradient)-to-[lr]$/',
    ];

    return array_any($patterns, fn (string $pattern): bool => preg_match($pattern, $utility) === 1);
}

it('forbids physical-direction Tailwind classes in resources/js', function (): void {
    $base = dirname(__DIR__, 2);
    $jsRoot = $base.'/resources/js';
    $allowed = []; // path => [token => reason]

    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($jsRoot));

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile()) {
            continue;
        }

        $path = $fileInfo->getPathname();

        if (! preg_match('/\.(ts|tsx)$/', $path)) {
            continue;
        }

        $relative = str_replace($base.'/', '', $path);

        if (str_starts_with($relative, 'resources/js/generated/')) {
            continue;
        }

        if (str_starts_with($relative, 'resources/js/wayfinder/')) {
            continue;
        }

        if (str_contains($relative, '/__tests__/')) {
            continue;
        }

        $files[] = [$path, $relative];
    }

    sort($files);

    $violations = [];

    foreach ($files as [$path, $relative]) {
        $lines = file($path, FILE_IGNORE_NEW_LINES);

        foreach ($lines as $index => $line) {
            $tokens = preg_split('/[\s"\'`]+/', $line);

            foreach ($tokens as $token) {
                if ($token === '') {
                    continue;
                }

                $wholeBanned = in_array($token, ['rtl:space-x-reverse', 'rtl:divide-x-reverse'], true);

                if (! $wholeBanned && preg_match('/^[!A-Za-z0-9\-\[\]=:\/.%_()&>*@,#^+~|$]+$/', $token) !== 1) {
                    continue;
                }

                [$variantChain, $utility] = logicalClassesSplitVariant($token);

                $utility = mb_ltrim($utility, '!');
                $utility = mb_ltrim($utility, '-');
                $utility = preg_replace('#/.*$#', '', $utility);

                $isBanned = $wholeBanned || logicalClassesUtilityIsBanned($utility);

                if (! $isBanned) {
                    continue;
                }

                if (str_contains($variantChain, 'rtl:') || str_contains($variantChain, 'ltr:')) {
                    continue;
                }
                $exempt = array_any(['side=left', 'side=right', 'side=top', 'side=bottom'], fn (string $needle): bool => str_contains($variantChain, $needle));

                if ($exempt) {
                    continue;
                }

                if (isset($allowed[$relative][$token])) {
                    continue;
                }

                $violations[] = $relative.':'.($index + 1).' '.$token;
            }
        }
    }

    expect($violations)->toBe([], implode("\n", $violations));
});

it('forbids physical-direction CSS in resources/css/app.css', function (): void {
    $base = dirname(__DIR__, 2);
    $cssPath = $base.'/resources/css/app.css';
    $allowedBySelector = [
        '&::after' => 'touch-target centering',
    ];

    $lines = file($cssPath, FILE_IGNORE_NEW_LINES);
    $violations = [];
    $currentSelector = '';

    foreach ($lines as $index => $line) {
        if (str_contains($line, '{')) {
            $currentSelector = mb_trim(preg_replace('/\{.*$/', '', $line));

            if ($currentSelector === '') {
                $currentSelector = mb_trim($line);
            }
        }

        $isBanned = false;

        if (preg_match('/(margin|padding|border)-(left|right)/', $line) === 1) {
            $isBanned = true;
        }

        if (preg_match('/text-align:\s*(left|right)/', $line) === 1) {
            $isBanned = true;
        }

        if (preg_match('/(float|clear):\s*(left|right)/', $line) === 1) {
            $isBanned = true;
        }

        if (preg_match('/^\s*(left|right)\s*:/', $line) === 1) {
            $isBanned = true;
        }

        if (! $isBanned) {
            continue;
        }

        if (array_key_exists($currentSelector, $allowedBySelector)) {
            continue;
        }

        $violations[] = 'resources/css/app.css:'.($index + 1).' '.mb_trim($line);
    }

    expect($violations)->toBe([], implode("\n", $violations));
});
