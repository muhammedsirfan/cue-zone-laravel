<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Enums\ActionEnum;
use App\Http\Controllers\Controller;
use App\Support\Search\SearchSources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

final class RecordSearchController extends Controller
{
    private const int MINIMUM_TERM_LENGTH = 2;

    private const int HITS_PER_SOURCE = 5;

    /**
     * Record hits for the command palette, grouped per source. A source the
     * user cannot read is skipped, and so is one whose pages do not exist in
     * the user's panel.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $term = mb_trim((string) $request->query('q', ''));

        if (mb_strlen($term) < self::MINIMUM_TERM_LENGTH) {
            return response()->json(['groups' => []]);
        }

        $user = $request->user();
        $groups = [];

        foreach (SearchSources::all() as $source) {
            if (! $user->can($source->entity()->key(ActionEnum::Read))) {
                continue;
            }

            try {
                $items = $source->query($user, $term)
                    ->limit(self::HITS_PER_SOURCE)
                    ->get()
                    ->map(fn (Model $record): array => $source->present($record, $user))
                    ->all();
            } catch (RouteNotFoundException) {
                continue;
            }

            if ($items !== []) {
                $groups[] = ['label' => $source->label(), 'items' => $items];
            }
        }

        return response()->json(['groups' => $groups]);
    }
}
