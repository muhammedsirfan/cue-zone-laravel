<?php

declare(strict_types=1);

namespace App\Support\DataTable;

use App\Helpers\Toast;
use App\Support\Exports\QueuedExports;
use App\Support\Exports\TableExport;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HasDataTable
{
    /**
     * Upper bound on a single bulk request. The largest page size offered is
     * 100 (config/datatable.php), so this leaves room for a select-all across a
     * couple of pages while keeping one request from turning into thousands of
     * model deletes, audit inserts and broadcasts.
     */
    private const int MAX_BULK_IDS = 200;

    protected function dataTable(Builder $subject): DataTable
    {
        return DataTable::for($subject);
    }

    /**
     * Answer a table's export request: stream it, or queue it when the filtered
     * result is over `exports.queue_threshold` rows and send the requester to
     * their exports page. The streamed path audits itself inside DataTable.
     *
     * @param  TableExport<*>  $definition
     */
    protected function exportResponse(Request $request, TableExport $definition, DataTable $table, string $filename): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        $user = $request->user();
        $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'csv';
        $params = QueuedExports::paramsFromQuery($request->query(), $definition);

        if ($definition->query($user, $params['filter'], $params['sort'])->count() > (int) config('exports.queue_threshold')) {
            $export = app(QueuedExports::class)->queue($user, $definition, $format, $params['filter'], $params['sort']);

            $export === null
                ? Toast::error(__('ui.exports.too_many'))
                : Toast::success(__('ui.exports.queued'), ['label' => __('ui.exports.view'), 'url' => route('exports.index')]);

            return to_route('exports.index');
        }

        return $format === 'xlsx'
            ? $table->toXlsx($filename, $definition->columns())
            : $table->toCsv($filename, $definition->columns());
    }

    /**
     * Validate `ids` and persist a new drag-and-drop order for a model using the
     * {@see \App\Traits\Reorderable} trait. Returns JSON (422 on failure) for the
     * data-table's `useHttp` reorder request.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    protected function reorderResponse(Request $request, string $model, bool $descending = false): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'ids' => ['required', 'array', 'max:'.self::MAX_BULK_IDS],
            // Strings so uuid route keys are accepted (numeric ids arrive as
            // strings from the frontend too).
            'ids.*' => ['string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $model::applyOrder($validator->validated()['ids'], $descending);

        return response()->json(['ok' => true]);
    }

    /**
     * Delete the models selected in a data-table bulk action, resolved by their
     * public route key (uuid). Each row is deleted through the model so events
     * (soft deletes, auditing) fire; pass `$each` to clean up related files or
     * relations before the row is removed. Returns the number of rows deleted.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @param  (callable(\Illuminate\Database\Eloquent\Model): void)|null  $each
     */
    protected function deleteSelected(Request $request, string $model, ?callable $each = null): int
    {
        return count($this->deleteSelectedKeys($request, $model, $each));
    }

    /**
     * {@see deleteSelected()}, returning the route keys of the rows it actually
     * deleted rather than a count: an Undo must restore those, not the ids the
     * request asked for (rows already trashed or gone are never touched).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @param  (callable(\Illuminate\Database\Eloquent\Model): void)|null  $each
     * @return list<string>
     */
    protected function deleteSelectedKeys(Request $request, string $model, ?callable $each = null): array
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::MAX_BULK_IDS],
            'ids.*' => ['string'],
        ]);

        $deleted = [];

        // Chunked rather than loaded in one go: each row still goes through the
        // model so events (soft deletes, auditing, broadcasts) fire, but the
        // whole selection is never held in memory at once.
        $model::query()
            ->whereIn(new $model()->getRouteKeyName(), $validated['ids'])
            ->chunkById(100, function ($records) use ($each, &$deleted): void {
                foreach ($records as $record) {
                    if ($each !== null) {
                        $each($record);
                    }

                    $record->delete();
                    $deleted[] = (string) $record->getRouteKey();
                }
            });

        return $deleted;
    }

    /**
     * Restore the soft-deleted rows among `$uuids`. Pass a trashed-only query
     * (`Model::onlyTrashed()`), so a uuid that is live or unknown is skipped
     * rather than failing the whole batch. `$restore` is the model's own
     * `restore()`, passed in because the trait cannot name `SoftDeletes` as a
     * type. Returns the number restored.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  EloquentBuilder<TModel>  $query
     * @param  list<string>  $uuids
     * @param  callable(TModel): bool  $restore
     */
    protected function restoreSelected(EloquentBuilder $query, array $uuids, callable $restore): int
    {
        $restored = 0;

        $query->whereIn($query->getModel()->getRouteKeyName(), $uuids)
            ->chunkById(100, function ($records) use ($restore, &$restored): void {
                foreach ($records as $record) {
                    if ($restore($record)) {
                        $restored++;
                    }
                }
            });

        return $restored;
    }

    /**
     * Back to the list a delete started from, keeping its filters, page and
     * tab. A delete from any other page (a record's own page) goes to the index
     * instead, because back would land on the record that no longer exists.
     */
    protected function redirectToList(string $indexRoute): RedirectResponse
    {
        $index = route($indexRoute);

        return parse_url(url()->previous(), PHP_URL_PATH) === parse_url($index, PHP_URL_PATH)
            ? back()
            : to_route($indexRoute);
    }
}
