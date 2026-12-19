<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Support\Direction;

/**
 * What the mail layout reads from `config/mail.php` `brand`, with values a mail
 * client can use: a hex colour and an absolute logo URL.
 */
final class Brand
{
    private const string FALLBACK_COLOR = '#18181b';

    public static function name(): string
    {
        return (string) config('mail.brand.name');
    }

    /**
     * A hex colour, because mail clients do not read CSS variables. Anything
     * else falls back, so a mistyped env value cannot break the markup.
     */
    public static function color(): string
    {
        $color = mb_trim((string) config('mail.brand.color'));

        return preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color) === 1 ? $color : self::FALLBACK_COLOR;
    }

    /**
     * Mail clients cannot resolve a relative path, so it is made absolute
     * against APP_URL.
     */
    public static function logoUrl(): string
    {
        $logo = (string) config('mail.brand.logo_url');

        return preg_match('#^https?://#i', $logo) === 1 ? $logo : mb_rtrim((string) config('app.url'), '/').'/'.mb_ltrim($logo, '/');
    }

    public static function footerAddress(): ?string
    {
        return self::configured('footer_address');
    }

    public static function supportEmail(): ?string
    {
        return self::configured('support_email');
    }

    public static function locale(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }

    public static function direction(): string
    {
        return Direction::of(app()->getLocale());
    }

    private static function configured(string $key): ?string
    {
        $value = mb_trim((string) config('mail.brand.'.$key));

        return $value === '' ? null : $value;
    }
}
