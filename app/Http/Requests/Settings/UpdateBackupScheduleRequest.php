<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Enums\BackupFrequency;
use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class UpdateBackupScheduleRequest extends BaseFormRequest
{
    /**
     * `GateHelper` throws on denial rather than returning a bool, so reaching
     * the `return` means the actor holds `update.backups`.
     */
    public function authorize(): bool
    {
        GateHelper::update(FoundationEntity::Backups);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'frequency' => ['required', Rule::enum(BackupFrequency::class)],
            'time' => ['required', 'date_format:H:i'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28'],
            'keep_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ];
    }
}
