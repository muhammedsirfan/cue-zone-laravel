<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\Mail\MailPreviews;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MailPreviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $labels = MailPreviews::labels();
        // A query array (`?mail[]=x`) is not a string, so it falls back like an unknown value.
        $mail = $request->query('mail');
        $requested = $request->query('locale');

        $key = is_string($mail) && array_key_exists($mail, $labels) ? $mail : array_key_first($labels);
        $locale = is_string($requested) && in_array($requested, config('app.locales'), true) ? $requested : (string) config('app.default_locale');

        return view('dev.mail-previews', [
            'labels' => $labels,
            'key' => $key,
            'locale' => $locale,
            'locales' => config('app.locales'),
            'preview' => MailPreviews::render($key, $locale),
        ]);
    }
}
