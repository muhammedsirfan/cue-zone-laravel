<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BackupFrequency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Throwable;

/**
 * Singleton settings row driving the scheduled backup (read in
 * routes/foundation/console.php). Edit it through Settings › Backups, never as a
 * multi-row resource — use {@see self::current()} to fetch/create the row.
 *
 * @mixin IdeHelperBackupSetting
 */
#[Fillable([
    'enabled',
    'frequency',
    'time',
    'day_of_week',
    'day_of_month',
    'keep_days',
])]
final class BackupSetting extends Model implements AuditableContract
{
    use Auditable;

    /**
     * Fetch the single settings row, creating it with defaults on first use.
     * Defaults are passed explicitly so the freshly-created instance is fully
     * populated in memory (not just at the database level).
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], [
            'enabled' => false,
            'frequency' => BackupFrequency::Daily->value,
            'time' => '02:00',
            'keep_days' => 7,
        ]);
    }

    /**
     * Whether the settings table is queryable yet.
     *
     * Both callers run at boot — FoundationServiceProvider and routes/foundation/console.php — so
     * this must never throw: on a fresh install the table does not exist, and
     * when the database is unreachable the connection attempt itself fails. In
     * either case the backup schedule is simply left unregistered, which keeps
     * `php artisan` usable (notably `migrate`, `config:clear`, and the `db:`
     * commands you need precisely when the database is down).
     */
    public static function isConfigured(): bool
    {
        try {
            return Schema::hasTable('backup_settings');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'frequency' => BackupFrequency::class,
            'day_of_week' => 'integer',
            'day_of_month' => 'integer',
            'keep_days' => 'integer',
        ];
    }
}
