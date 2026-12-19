<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/** Shape only, per record type; TicketRecords decides whether it may be written now. */
final class RecordRequest extends BaseFormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $text = ['required', 'string', 'max:2000'];
        $optional = ['nullable', 'string', 'max:2000'];
        $money = ['numeric', 'min:0', 'max:9999999'];

        return match ($this->route('type')) {
            'inspection' => ['findings' => $text],
            'estimate' => [
                'lines' => ['required', 'array', 'min:1', 'max:50'],
                'lines.*.kind' => ['required', 'in:part,labour,other'],
                'lines.*.description' => ['required', 'string', 'max:255'],
                'lines.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:999'],
                'lines.*.unit_price' => ['required', ...$money],
                'notes' => $optional,
            ],
            'approval' => [
                'decision' => ['required', 'in:approved,rejected'],
                'decided_by_name' => ['required', 'string', 'max:120'],
                'channel' => ['required', 'in:in_person,phone,message'],
                'reason' => ['nullable', 'required_if:decision,rejected', 'string', 'max:500'],
            ],
            'repair' => ['notes' => $text],
            'test' => ['outcome' => ['required', 'in:passed,failed'], 'notes' => $optional],
            default => [
                'collected_by_name' => ['required', 'string', 'max:120'],
                'amount_collected' => ['nullable', ...$money],
                'notes' => $optional,
            ],
        };
    }
}
