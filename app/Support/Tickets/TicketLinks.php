<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Ticket;
use App\Support\Tenancy\VendorContext;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * A ticket's two signed links. The tracking link (/t/…) goes to the customer:
 * holding it is the proof, so it carries only the ticket id and a signature.
 * The scan link (/s/…) is printed on the label and only opens for the shop's
 * staff. Raising the ticket's matching version revokes a link.
 *
 * Token: key id (1) + ticket uuid as base64url (22) + 12 bytes of HMAC (16).
 */
final class TicketLinks
{
    public const string TRACK = 'track';

    public const string SCAN = 'scan';

    private const string KEY_ID = '1';

    public const string PATTERN = '[A-Za-z0-9_-]{39}';

    public static function token(Ticket $ticket, string $purpose): string
    {
        $id = hex2bin(str_replace('-', '', $ticket->uuid));

        return self::KEY_ID.self::encode((string) $id).self::encode(self::signature($ticket->uuid, $purpose, self::version($ticket, $purpose)));
    }

    public static function trackingUrl(Ticket $ticket): string
    {
        return route('tracking.show', self::token($ticket, self::TRACK));
    }

    public static function scanUrl(Ticket $ticket): string
    {
        return route('scan.show', self::token($ticket, self::SCAN));
    }

    /**
     * The ticket a token names, if its signature matches the ticket's current
     * version. Looked up across vendors: the caller enters the ticket's vendor.
     */
    public static function resolve(string $token, string $purpose): ?Ticket
    {
        if (preg_match('/^'.self::PATTERN.'$/', $token) !== 1 || $token[0] !== self::KEY_ID) {
            return null;
        }

        $raw = self::decode(mb_substr($token, 1, 22));
        if (mb_strlen($raw, '8bit') !== 16) {
            return null;
        }

        $hex = bin2hex($raw);
        $uuid = sprintf('%s-%s-%s-%s-%s', mb_substr($hex, 0, 8), mb_substr($hex, 8, 4), mb_substr($hex, 12, 4), mb_substr($hex, 16, 4), mb_substr($hex, 20, 12));

        $ticket = app(VendorContext::class)->asPlatform(fn (): ?Ticket => Ticket::query()->with('vendor')->where('uuid', $uuid)->first());

        if (! $ticket instanceof Ticket) {
            return null;
        }

        $expected = self::encode(self::signature($uuid, $purpose, self::version($ticket, $purpose)));

        if (! hash_equals($expected, mb_substr($token, 23))) {
            return null;
        }

        $disabled = $purpose === self::TRACK ? $ticket->tracking_revoked_at : $ticket->scan_revoked_at;

        return $disabled === null ? $ticket : null;
    }

    public static function svg(string $url, int $size = 220): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        // Drop the XML prolog so the markup can be inlined in the page.
        return mb_trim((string) preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($url)));
    }

    /**
     * @return array{url: string, svg: string}
     */
    public static function present(Ticket $ticket, string $purpose): array
    {
        $url = $purpose === self::TRACK ? self::trackingUrl($ticket) : self::scanUrl($ticket);

        return ['url' => $url, 'svg' => self::svg($url)];
    }

    private static function version(Ticket $ticket, string $purpose): int
    {
        return $purpose === self::TRACK ? $ticket->tracking_version : $ticket->scan_version;
    }

    private static function signature(string $uuid, string $purpose, int $version): string
    {
        $message = $purpose === self::TRACK ? "track:{$uuid}:{$version}" : "{$uuid}:{$version}";

        return mb_substr(hash_hmac('sha256', $message, self::key(), true), 0, 12, '8bit');
    }

    /** A key for this purpose only, derived from the app key. */
    private static function key(): string
    {
        return hash_hmac('sha256', 'ticket-links', (string) config('app.key'), true);
    }

    private static function encode(string $bytes): string
    {
        return mb_rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
