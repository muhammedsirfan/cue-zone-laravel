<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\DataExport;
use App\Models\User;
use App\Support\Audit\ImpersonationAwareUserResolver;
use App\Support\Exports\QueuedExports;
use App\Support\Exports\TableExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The caller's own background exports. Self-scoped throughout, like the inbox:
 * every lookup starts from {@see DataExport::visibleTo()}, so another
 * person's export is a 404 and not a 403 that confirms it exists.
 */
final class ExportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $exports = DataExport::query()
            ->visibleTo($user, ImpersonationAwareUserResolver::impersonator()?->getKey())
            ->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('settings/exports', [
            'exports' => $exports->map(fn (DataExport $export): array => [
                'uuid' => $export->uuid,
                'label' => QueuedExports::find($export->key)?->label() ?? $export->key,
                'format' => $export->format,
                'status' => $export->status->value,
                'rows' => $export->rows,
                'expires_at' => $export->expires_at?->toIso8601String(),
                'created_at' => $export->created_at?->toIso8601String(),
                'download_url' => $this->canDownload($export, $user) ? route('exports.download', $export->uuid) : null,
            ])->all(),
            'open' => $exports->contains(fn (DataExport $export): bool => $export->status->isOpen()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $validated = $request->validate([
            'key' => ['required', 'string', Rule::in(QueuedExports::all()->keys()->all())],
            'format' => ['required', Rule::in(['csv', 'xlsx'])],
            'query' => ['nullable', 'string', 'max:2000'],
        ]);

        $definition = QueuedExports::all()->get($validated['key']);

        abort_unless($definition instanceof TableExport && QueuedExports::permits($definition, $user), 403);

        parse_str((string) ($validated['query'] ?? ''), $query);
        $params = QueuedExports::paramsFromQuery($query, $definition);

        $export = app(QueuedExports::class)->queue($user, $definition, $validated['format'], $params['filter'], $params['sort']);

        if ($export === null) {
            Toast::error(__('ui.exports.too_many'));

            return back();
        }

        Toast::success(__('ui.exports.queued'), ['label' => __('ui.exports.view'), 'url' => route('exports.index')]);

        return back();
    }

    public function download(Request $request, string $export): StreamedResponse
    {
        $user = $this->user($request);

        // The row alone decides which file: the path comes from the database,
        // never from the URL, and an export that is not yours does not exist.
        $record = DataExport::query()
            ->visibleTo($user, ImpersonationAwareUserResolver::impersonator()?->getKey())
            ->where('uuid', $export)
            ->firstOrFail();

        abort_unless($record->isDownloadable(), 404);

        $definition = QueuedExports::find($record->key);

        abort_unless($definition instanceof \App\Contracts\QueuedExport, 404);
        abort_unless(QueuedExports::permits($definition, $user), 403);

        $disk = Storage::disk($record->disk);
        $path = (string) $record->path;

        abort_unless($disk->exists($path), 404);

        return $disk->download(
            $path,
            $record->key.'-'.$record->created_at?->format('Ymd-His').'.'.$record->format,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
        );
    }

    private function canDownload(DataExport $export, User $user): bool
    {
        $definition = QueuedExports::find($export->key);

        return $export->isDownloadable() && $definition instanceof \App\Contracts\QueuedExport && QueuedExports::permits($definition, $user);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
