<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HoldReason;
use App\Enums\TicketPriority;
use App\Enums\TicketResolution;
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
 * @property int $stage_seq
 * @property int $version
 * @property TicketPriority $priority
 * @property bool $on_hold
 * @property ?HoldReason $hold_reason
 * @property ?string $hold_note
 * @property ?CarbonInterface $hold_since
 * @property ?TicketResolution $resolution
 * @property string $problem
 * @property array<string, mixed>|null $visit_details
 * @property ?int $assigned_to
 * @property ?int $created_by
 * @property ?string $estimated_cost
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
#[Fillable(['number', 'service_device_id', 'vendor_customer_id', 'service_template_id', 'status', 'stage_seq', 'version', 'priority', 'on_hold', 'hold_reason', 'hold_note', 'hold_since', 'resolution', 'problem', 'visit_details', 'assigned_to', 'created_by', 'estimated_cost', 'final_amount', 'expected_delivery_on', 'closed_at'])]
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

    /**
     * Photos still shown; a removed one stays in the table.
     *
     * @return HasMany<TicketPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(TicketPhoto::class)->whereNull('removed_at')->orderBy('id');
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Estimate, $this>
     */
    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Approval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<RepairEntry, $this>
     */
    public function repairEntries(): HasMany
    {
        return $this->hasMany(RepairEntry::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<TestResult, $this>
     */
    public function testResults(): HasMany
    {
        return $this->hasMany(TestResult::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Handover, $this>
     */
    public function handovers(): HasMany
    {
        return $this->hasMany(Handover::class)->orderByDesc('id');
    }

    /** The newest estimate is the one that counts. */
    public function currentEstimate(): ?Estimate
    {
        return $this->estimates()->first();
    }

    /** The answer to the newest estimate; a revised estimate needs a new one. */
    public function currentApproval(): ?Approval
    {
        $estimate = $this->currentEstimate();

        return $estimate instanceof Estimate ? $this->approvals()->where('estimate_id', $estimate->id)->first() : null;
    }

    /** The customer may answer while the latest estimate is waiting on them. */
    public function awaitsCustomerDecision(): bool
    {
        return $this->isOpen() && ! $this->on_hold && $this->status === TicketStatus::Approval
            && $this->currentEstimate() instanceof Estimate && ! $this->currentApproval() instanceof Approval;
    }

    /** Open and past the promised day, as `$today` falls in the shop's time zone. */
    public function isOverdue(string $today): bool
    {
        return $this->isOpen() && $this->expected_delivery_on !== null && $this->expected_delivery_on->toDateString() < $today;
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'on_hold' => 'boolean',
            'hold_reason' => HoldReason::class,
            'hold_since' => 'datetime',
            'priority' => TicketPriority::class,
            'resolution' => TicketResolution::class,
            'visit_details' => 'array',
            'estimated_cost' => 'decimal:2',
            'final_amount' => 'decimal:2',
            'expected_delivery_on' => 'date',
            'closed_at' => 'datetime',
        ];
    }
}
