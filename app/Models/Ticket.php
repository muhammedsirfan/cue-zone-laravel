<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One visit of a device. Status only changes through
 * {@see \App\Support\Tickets\TicketWorkflow}, which writes the timeline.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property string $number
 * @property int $service_device_id
 * @property int $vendor_customer_id
 * @property int $service_template_id
 * @property TicketStatus $status
 * @property ?TicketStatus $held_from
 * @property string $problem
 * @property array<string, mixed>|null $visit_details
 * @property ?int $assigned_to
 * @property ?int $created_by
 * @property ?string $diagnosis
 * @property ?string $estimated_cost
 * @property ?string $decision
 * @property ?string $final_amount
 * @property ?CarbonInterface $expected_delivery_on
 * @property ?CarbonInterface $closed_at
 * @property ?CarbonInterface $created_at
 * @property-read ServiceDevice $device
 * @property-read VendorCustomer $customer
 * @property-read ServiceTemplate $template
 * @property-read ?User $assignee
 * @property-read ?User $creator
 */
#[Fillable(['number', 'service_device_id', 'vendor_customer_id', 'service_template_id', 'status', 'held_from', 'problem', 'visit_details', 'assigned_to', 'created_by', 'diagnosis', 'estimated_cost', 'decision', 'final_amount', 'expected_delivery_on', 'closed_at'])]
final class Ticket extends Model implements AuditableContract
{
    /** @use HasFactory<TicketFactory> */
    use Auditable, BelongsToVendor, HasFactory, HasUuid;

    /**
     * @return BelongsTo<ServiceDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(ServiceDevice::class, 'service_device_id')->withTrashed();
    }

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
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<TicketEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderByDesc('id');
    }

    /**
     * Notes staff chose to show the customer, oldest first.
     *
     * @return HasMany<TicketEvent, $this>
     */
    public function publicNotes(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->where('type', 'note')->where('is_public', true)->orderBy('id');
    }

    /**
     * @return HasMany<CallbackRequest, $this>
     */
    public function callbacks(): HasMany
    {
        return $this->hasMany(CallbackRequest::class)->latest('id');
    }

    /** The customer may approve or decline while the estimate is waiting on them. */
    public function awaitsCustomerDecision(): bool
    {
        return $this->status === TicketStatus::Diagnosed && $this->estimated_cost !== null && $this->decision === null;
    }

    public function isOpen(): bool
    {
        return ! $this->status->isClosed();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'held_from' => TicketStatus::class,
            'visit_details' => 'array',
            'estimated_cost' => 'decimal:2',
            'final_amount' => 'decimal:2',
            'expected_delivery_on' => 'date',
            'closed_at' => 'datetime',
        ];
    }
}
