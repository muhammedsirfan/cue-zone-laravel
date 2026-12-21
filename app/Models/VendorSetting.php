<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\FileHelper;
use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * The shop's own branding and contact details, edited by the Vendor Admin.
 * Kept apart from `vendors`, which is the Super Admin's record of the account.
 *
 * @property int $id
 * @property int $vendor_id
 * @property ?string $display_name
 * @property ?string $logo
 * @property string $brand_color
 * @property ?string $phone
 * @property ?string $email
 * @property ?string $address
 * @property ?string $tax_number
 * @property string $tax_percent
 * @property ?string $ticket_terms
 * @property string $ticket_prefix
 */
#[Fillable(['display_name', 'logo', 'brand_color', 'phone', 'email', 'address', 'tax_number', 'tax_percent', 'ticket_terms', 'ticket_prefix'])]
final class VendorSetting extends Model implements AuditableContract
{
    use Auditable, BelongsToVendor;

    protected function casts(): array
    {
        return [
            'step_names' => 'array',
            'voice_enabled' => 'boolean',
            'voice_languages' => 'array',
            'label_sizes' => 'array',
            'bookings_enabled' => 'boolean',
            'chat_enabled' => 'boolean',
        ];
    }

    public static function current(): self
    {
        $settings = self::query()->firstOrCreate([]);

        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
    }

    public function logoUrl(): ?string
    {
        return FileHelper::url($this->logo);
    }
}
