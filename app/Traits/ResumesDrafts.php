<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Draft;
use Illuminate\Http\Request;

/**
 * Draft handling for the page controllers that own a form.
 *
 * Both helpers scope by the caller, so a controller cannot read or discard a
 * draft belonging to anyone else — the same reasoning the routes and the model
 * follow, repeated where it is needed.
 *
 * @phpstan-require-extends \App\Http\Controllers\Controller
 */
trait ResumesDrafts
{
    /**
     * The caller's saved draft for one form, or null when they have none. The
     * page decides whether to offer it; nothing here reads the payload.
     *
     * @return array{payload: array<string, mixed>, saved_at: string}|null
     */
    protected function draftFor(Request $request, string $formKey): ?array
    {
        $draft = Draft::query()
            ->where('user_id', $request->user()?->getKey())
            ->where('form_key', $formKey)
            ->first();

        return $draft
            ? ['payload' => $draft->payload, 'saved_at' => $draft->updated_at->toIso8601String()]
            : null;
    }

    /**
     * Called once the real record exists: the draft has done its job, and leaving
     * it behind would repopulate the form the user thought they had finished.
     */
    protected function forgetDraft(Request $request, string $formKey): void
    {
        Draft::query()
            ->where('user_id', $request->user()?->getKey())
            ->where('form_key', $formKey)
            ->delete();
    }
}
