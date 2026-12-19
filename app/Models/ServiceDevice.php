<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Database\Factories\ServiceDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A customer's item being serviced. Carries the permanent QR token printed on
 * its sticker; every visit is a ticket against it, so its history is complete.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $vendor_customer_id
 * @property ?int $service_template_id
 * @property string $code
 * @property string $qr_token
 * @property string $label
 * @property ?string $serial
 * @property array<string, mixed>|null $details
 * @property-read VendorCustomer $customer
 * @property-read ?ServiceTemplate $template
 */
#[Fillable(['vendor_customer_id', 'service_template_id', 'code', 'qr_token', 'label', 'serial', 'details'])]
final class ServiceDevice extends Model implements AuditableContract
{
    /** @use HasFactory<ServiceDeviceFactory> */
    use Auditable, BelongsToVendor, HasFactory, HasUuid, SoftDeletes;

    /** @var list<string> */
    protected $auditExclude = ['qr_token'];

    /**
     * @return BelongsTo<VendorCustomer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(VendorCustomer::class, 'vendor_customer_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ServiceTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ServiceTemplate::class, 'service_template_id')->withTrashed();
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function openTicket(): ?Ticket
    {
        return $this->tickets()->whereIn('status', TicketStatus::openValues())->latest('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
