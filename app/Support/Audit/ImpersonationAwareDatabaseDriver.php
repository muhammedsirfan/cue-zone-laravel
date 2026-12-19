<?php

declare(strict_types=1);

namespace App\Support\Audit;

use OwenIt\Auditing\Contracts\Audit;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Drivers\Database;

/**
 * The database audit driver, plus an "acting as" marker.
 *
 * {@see ImpersonationAwareUserResolver} already records the impersonator as the
 * causer, which is the identity that matters for accountability. This stamps
 * the *impersonated* account onto the audit's tags so the trail also shows whose
 * account the change was made through — both halves of "who did this, and as
 * whom". Done here rather than via each model's `generateTags()` so it applies
 * to every auditable model without touching any of them, and without the extra
 * UPDATE an `Audited` listener would cost.
 */
final class ImpersonationAwareDatabaseDriver extends Database
{
    public function audit(Auditable $model): ?Audit
    {
        $attributes = $model->toAudit();

        $impersonated = ImpersonationAwareUserResolver::impersonatedUser();

        if ($impersonated instanceof \App\Models\User) {
            $attributes['tags'] = $this->withTag($attributes['tags'] ?? null, 'impersonating:'.$impersonated->getKey());
        }

        return $model->withSavepointIfNeeded(
            fn (): Audit => $model->audits()->getModel()::query()->create($attributes)
        );
    }

    /**
     * Append a tag to the package's comma-separated `tags` column.
     */
    private function withTag(?string $tags, string $tag): string
    {
        $existing = array_filter(explode(',', (string) $tags), static fn (string $value): bool => $value !== '');
        $existing[] = $tag;

        return implode(',', $existing);
    }
}
