<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Enums\TicketStatus;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Shape only; TicketWorkflow decides whether the move is allowed for this user. */
final class TransitionRequest extends BaseFormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'final_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'expected_delivery_on' => ['nullable', 'date'],
        ];
    }
}
