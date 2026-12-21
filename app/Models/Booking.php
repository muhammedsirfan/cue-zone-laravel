<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

final class Booking extends Model
{
    use BelongsToVendor, HasUuid;

    protected $fillable = ['name', 'phone', 'email', 'problem', 'address', 'latitude', 'longitude'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function handleOnce(User $user, ?Ticket $ticket): void
    {
        if ($this->status !== 'new') {
            throw ValidationException::withMessages(['booking' => 'This booking has already been handled.']);
        }
        $this->handled_by = $user->id;
        $this->ticket_id = $ticket?->id;
        $this->status = $ticket ? 'converted' : 'dismissed';
        $this->save();
    }
}
