<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\ServiceDevice;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The device sticker's QR: a public URL carrying only the random token, so the
 * sticker reveals nothing until the scanner signs in or proves the phone number.
 */
final class DeviceQr
{
    public static function url(ServiceDevice $device): string
    {
        return route('qr.show', $device->qr_token);
    }

    public static function svg(ServiceDevice $device, int $size = 220): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        // Drop the XML prolog so the markup can be inlined in the page.
        return mb_trim((string) preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString(self::url($device))));
    }

    /**
     * @return array{url: string, svg: string}
     */
    public static function present(ServiceDevice $device): array
    {
        return ['url' => self::url($device), 'svg' => self::svg($device)];
    }
}
