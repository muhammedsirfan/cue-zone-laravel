<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Database\Factories\VendorCustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A walk-in customer of one vendor (no login). Unique per vendor by phone.
 * Not the foundation's `Customer`, which is a mobile-app account.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property string $name
 * @property string $phone
 * @property ?string $email
 * @property string $preferred_language
 * @property ?string $notes
 * @property bool $recording_consent
 * @property ?\Carbon\CarbonInterface $recording_consent_at
 */
#[Fillable(['name', 'phone', 'email', 'preferred_language', 'notes', 'recording_consent', 'recording_consent_at'])]
final class VendorCustomer extends Model implements AuditableContract
{
    /** @use HasFactory<VendorCustomerFactory> */
    use Auditable, BelongsToVendor, HasFactory, HasUuid, SoftDeletes;

    /** Digits and a leading plus only, so the same number typed two ways matches. */
    public static function normalisePhone(string $phone): string
    {
        $trimmed = mb_trim($phone);

        return (str_starts_with($trimmed, '+') ? '+' : '').preg_replace('/\D+/', '', $trimmed);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['recording_consent' => 'boolean', 'recording_consent_at' => 'datetime'];
    }
}
