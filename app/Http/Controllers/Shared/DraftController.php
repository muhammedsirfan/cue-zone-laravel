<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\StoreDraftRequest;
use App\Models\Draft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class DraftController extends Controller
{
    /**
     * Autosave: one row per (user, form), overwritten. The secret fields are
     * stripped before the write, so a password typed and then cleared in a
     * half-finished form is never persisted in the first place.
     */
    public function store(StoreDraftRequest $request): JsonResponse
    {
        $draft = Draft::query()->updateOrCreate(
            ['form_key' => $request->validated('form_key'), 'user_id' => $request->user()->id],
            ['payload' => Draft::stripSecrets($request->validated('payload'))],
        );

        return response()->json(['saved_at' => $draft->updated_at->toIso8601String()]);
    }

    /**
     * Discard the draft once its form has been submitted, so returning to the
     * page does not resurrect what was already saved. Scoped to the caller: a
     * draft is only ever theirs to throw away.
     */
    public function destroy(Request $request, string $formKey): Response
    {
        Draft::query()->where('user_id', $request->user()->id)->where('form_key', $formKey)->delete();

        return response()->noContent();
    }
}
