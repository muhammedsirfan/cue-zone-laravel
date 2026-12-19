<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * What an erasure actually removed.
 *
 * Counts only, never values: this is written into the audit trail as the receipt
 * for the erasure, and a receipt that quoted the erased name would undo the work.
 */
final readonly class ErasureReport
{
    /**
     * @param  array<string, int>  $counts
     * @param  list<ErasureRefusal>  $refusals  Non-empty means nothing was erased.
     */
    public function __construct(
        public array $counts = [],
        public int $filesPurged = 0,
        public bool $alreadyErased = false,
        public bool $dryRun = false,
        public array $refusals = [],
    ) {}

    /** @param  list<ErasureRefusal>  $refusals */
    public static function refused(array $refusals, bool $dryRun = false): self
    {
        return new self(dryRun: $dryRun, refusals: $refusals);
    }

    public static function alreadyErased(): self
    {
        return new self(alreadyErased: true);
    }

    public function isRefused(): bool
    {
        return $this->refusals !== [];
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'counts' => $this->counts,
            'files_purged' => $this->filesPurged,
            'total' => $this->total(),
        ];
    }
}
