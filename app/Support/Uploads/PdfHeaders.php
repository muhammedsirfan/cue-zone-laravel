<?php

declare(strict_types=1);

namespace App\Support\Uploads;

/**
 * The one place that owns the headers a PDF response carries.
 *
 * A PDF renders inline in our origin, so `Content-Security-Policy: sandbox` stops its
 * scripts and embedded content running with this origin's privileges, and `nosniff`
 * stops a browser re-typing the bytes. Every route that serves a stored file passes its
 * header set through here.
 */
final class PdfHeaders
{
    public const string MIME = 'application/pdf';

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string> the headers, plus the PDF set when the mime is a PDF
     */
    public static function with(?string $mime, array $headers = []): array
    {
        if ($mime === null || mb_strtolower(mb_trim(strtok($mime, ';'))) !== self::MIME) {
            return $headers;
        }

        return [
            ...$headers,
            'Content-Type' => self::MIME,
            'Content-Security-Policy' => 'sandbox',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
