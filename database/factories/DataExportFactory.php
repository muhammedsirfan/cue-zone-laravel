<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExportStatus;
use App\Models\DataExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DataExport>
 */
final class DataExportFactory extends Factory
{
    protected $model = DataExport::class;

    /**
     * @return array<model-property<DataExport>, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'key' => 'audits',
            'format' => 'csv',
            'filters' => ['filter' => [], 'sort' => null],
            'status' => ExportStatus::Queued,
            'disk' => (string) config('exports.disk', 'local'),
        ];
    }

    public function ready(): self
    {
        return $this->state(fn (): array => [
            'status' => ExportStatus::Ready,
            'rows' => 3,
            'expires_at' => now()->addDays(7),
        ]);
    }
}
