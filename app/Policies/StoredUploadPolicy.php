<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StoredUpload;
use App\Models\User;

final class StoredUploadPolicy
{
    /**
     * A signed URL proves we minted it, not who is holding it. Links leak through
     * `Referer`, proxy logs and screenshots, so possession alone must not grant a
     * read of someone else's file.
     *
     * Main users are exempt because a campaign's private attachment has to stay
     * previewable by admins other than the one who composed it.
     */
    public function view(User $user, StoredUpload $upload): bool
    {
        return $upload->user_id === $user->id || $user->isMainUser();
    }
}
