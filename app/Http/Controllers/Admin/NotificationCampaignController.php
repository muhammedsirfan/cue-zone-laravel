<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\DevicePlatformEnum;
use App\Enums\FoundationEntity;
use App\Enums\NotificationCategoryEnum;
use App\Helpers\FileHelper;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCampaignRequest;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Models\Role;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Audit\AuditTrail;
use App\Support\Audit\SecurityAudit;
use App\Support\DataTable\DataTable;
use App\Support\DataTable\HasDataTable;
use App\Support\Notifications\CampaignAudience;
use App\Support\Notifications\CampaignChannelManager;
use App\Support\Notifications\CampaignSmsEstimator;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Traits\ResumesDrafts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\QueryBuilder\AllowedFilter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Compose, schedule and review push notification campaigns.
 */
final class NotificationCampaignController extends Controller
{
    use HasDataTable;
    use ResumesDrafts;

    public function index()
    {
        GateHelper::read(FoundationEntity::Notifications);

        return Inertia::render('admin/notifications/index', [
            'campaigns' => Inertia::defer(fn (): array => $this->campaignsTable()->toArray()),
        ]);
    }

    public function create(Request $request)
    {
        GateHelper::create(FoundationEntity::Notifications);

        return Inertia::render('admin/notifications/add', [
            'draft' => $this->draftFor($request, 'notifications.create'),
            'options' => $this->composerOptions(),
        ]);
    }

    public function store(StoreCampaignRequest $request): RedirectResponse
    {
        GateHelper::create(FoundationEntity::Notifications);

        $validated = $request->validated();
        $audience = CampaignAudienceEnum::from($validated['audience']);
        $channels = CampaignChannelEnum::fromValues($validated['channels']);
        $category = NotificationCategoryEnum::from($validated['category']);
        $scheduled = (bool) $request->boolean('schedule');

        $campaign = NotificationCampaign::query()->create([
            'title' => $validated['title'],
            'body' => $validated['body'],
            'channels' => array_column($channels, 'value'),
            // Only the selected channels' extras are stored, so a deselected
            // channel cannot leave a stale subject behind.
            'content' => $this->prepareContent(
                CampaignChannelEnum::pruneContent($validated['content'] ?? [], $channels),
                $request->user()->id,
            ),
            'category' => $category,
            'audience' => $audience,
            // Only the chosen mode's filters are stored, so a leftover selection
            // cannot silently narrow the send.
            'filters' => $audience->pruneFilters($validated['filters'] ?? []),
            // Derived, never free text: a topic IS a category, so the two can
            // never drift apart and a topic send cannot escape the opt-out.
            'topic' => $audience->topicFor($category),
            'state' => $scheduled ? CampaignStateEnum::Scheduled : CampaignStateEnum::Queued,
            'scheduled_at' => $scheduled ? $validated['scheduled_at'] : null,
            'created_by' => $request->user()->id,
        ]);

        if ($scheduled) {
            Toast::success('Campaign scheduled. It will send at the time you chose.');
        } else {
            SendNotificationCampaignJob::dispatch($campaign);
            Toast::success('Campaign queued. Delivery is running in the background.');
        }

        $this->forgetDraft($request, 'notifications.create');

        return to_route('admin.notifications.index');
    }

    public function show(NotificationCampaign $notification)
    {
        GateHelper::read(FoundationEntity::Notifications);

        $notification->load('creator', 'deliveries');

        return Inertia::render('admin/notifications/show', [
            'campaign' => [
                ...$notification->toArray(),
                'created_by_name' => $notification->creator?->name,
            ],
            'audits' => Inertia::defer(fn (): array => $notification->audits()
                ->with('user')
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(fn ($audit): array => [
                    'id' => $audit->id,
                    'event' => $audit->event,
                    'user' => AuditTrail::actorName($audit->user),
                    'created_at' => $audit->created_at?->toIso8601String(),
                    'modified' => is_array($modified = $audit->getModified()) ? array_keys($modified) : [],
                ])
                ->all()),
        ]);
    }

    /**
     * Live per-channel reach for the compose page, resolved with the same
     * channel implementations the send job uses — so the number shown is the
     * number that will actually be attempted, opt-outs already deducted.
     */
    public function preview(Request $request, CampaignChannelManager $channels, CampaignSmsEstimator $sms): JsonResponse
    {
        GateHelper::create(FoundationEntity::Notifications);

        $validated = $request->validate([
            'audience' => ['required', 'string'],
            'category' => ['required', 'string'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string'],
            // The same value validation the store request applies. `pruneFilters()`
            // is a KEY allowlist only, so without this a malformed value reaches
            // the resolver: a bad date throws out of Carbon::parse(), and an array
            // where a string belongs throws on the (string) cast — each turning a
            // typo into a 500.
            'filters' => ['nullable', 'array'],
            'filters.registered_from' => ['nullable', 'date'],
            'filters.registered_to' => ['nullable', 'date'],
            'filters.active_since' => ['nullable', 'date'],
            'filters.search' => ['nullable', 'string', 'max:255'],
            'filters.roles' => ['nullable', 'array'],
            'filters.roles.*' => ['string'],
            'filters.user_status' => ['nullable', 'array'],
            'filters.user_status.*' => ['integer'],
            'filters.user_uuids' => ['nullable', 'array'],
            'filters.user_uuids.*' => ['string', 'uuid'],
            'filters.customer_uuids' => ['nullable', 'array'],
            'filters.customer_uuids.*' => ['string', 'uuid'],
            'filters.locales' => ['nullable', 'array'],
            'filters.locales.*' => ['string', 'max:16'],
            // The SMS estimate follows the text and the day it goes out.
            'body' => ['nullable', 'string', 'max:1000'],
            'content.sms.body' => ['nullable', 'string', 'max:640'],
            'schedule' => ['nullable', 'boolean'],
            'scheduled_at' => ['nullable', 'date'],
            'filters.platforms' => ['nullable', 'array'],
            'filters.platforms.*' => ['string'],
            'filters.app_versions' => ['nullable', 'array'],
            'filters.app_versions.*' => ['string', 'max:32'],
        ]);

        $audience = CampaignAudienceEnum::tryFrom($validated['audience']);
        $category = NotificationCategoryEnum::tryFrom($validated['category']);

        // Firebase fans topics out itself, so the recipient set is unknowable.
        if ($audience === null || $category === null || ! $audience->resolvesToTokens()) {
            return response()->json(['countable' => false, 'users' => null, 'channels' => []]);
        }

        // A campaign is not persisted yet at preview time, so the channels are
        // asked about an unsaved model rather than a stored one.
        $draft = new NotificationCampaign([
            'audience' => $audience,
            'category' => $category,
            // The raw input, not `$validated`: declaring nested `filters.*` rules
            // narrows validated() to just those keys, which silently dropped
            // every other filter. `pruneFilters()` is the real allowlist here —
            // the rules above exist to reject malformed dates, not to select.
            'filters' => $audience->pruneFilters($request->array('filters')),
            'body' => (string) ($validated['body'] ?? ''),
            'content' => ['sms' => ['body' => $validated['content']['sms']['body'] ?? null]],
            'scheduled_at' => $request->boolean('schedule') ? ($validated['scheduled_at'] ?? null) : null,
        ]);
        $draft->setRelation('creator', $request->user());

        $selected = CampaignChannelEnum::fromValues($validated['channels'] ?? []);
        $reach = [];

        foreach ($selected as $channel) {
            $reach[$channel->value] = $audience->offersChannel($channel)
                ? $channels->for($channel)->reachableCount($draft)
                : 0;
        }

        if ($audience->isCustomer()) {
            return response()->json([
                'countable' => true,
                'users' => CustomerCampaignAudience::fromCampaign($draft)->recipientCount($selected, $category),
                'channels' => $reach,
                'sms' => in_array(CampaignChannelEnum::Sms, $selected, true) ? $sms->estimate($draft)->toArray() : null,
            ]);
        }

        return response()->json([
            'countable' => true,
            'users' => CampaignAudience::fromArray($draft->filters ?? [], $request->user())
                ->userCount(CampaignChannelEnum::Fcm, $category),
            'channels' => $reach,
            'sms' => null,
        ]);
    }

    /**
     * Typeahead for the "specific users" audience mode, shaped as `?q=&page=`
     * for XFormDropdown. Panel-scoped, so a staff operator cannot discover
     * admin-panel users.
     */
    public function users(Request $request): JsonResponse
    {
        GateHelper::create(FoundationEntity::Notifications);

        $term = (string) $request->input('q', '');
        $actor = $request->user();

        $users = User::query()
            ->when($term !== '', fn ($query) => $query->where(
                fn (\Illuminate\Contracts\Database\Query\Builder $inner) => $inner
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"),
            ))
            ->unless($actor->isSuperAdmin(), fn ($query) => $query->whereHas(
                'roles',
                fn (\Illuminate\Contracts\Database\Query\Builder $role) => $role->where('panel', $actor->panel()?->value),
            ))
            ->orderBy('name')
            ->limit(20)
            ->get(['uuid', 'name', 'email']);

        return response()->json($users);
    }

    /**
     * Typeahead for the "specific customers" audience mode, shaped like {@see self::users()}.
     *
     * Customers are the app's public and this is a lookup over all of them, so it is
     * super-admin only (the foundation has no customer entity to grant), needs a real
     * search term, shows only masked emails and leaves a trail.
     */
    public function customers(Request $request): JsonResponse
    {
        GateHelper::create(FoundationEntity::Notifications);

        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $term = mb_trim((string) $request->input('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $like = addcslashes($term, '%_\\');

        $customers = Customer::query()
            ->active()
            ->whereNull('erased_at')
            ->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$like}%")
                ->orWhere('email', 'like', "%{$like}%"))
            ->orderBy('name')
            ->limit(20)
            ->get(['uuid', 'name', 'email']);

        // The term is not recorded: it is usually someone's name or email.
        SecurityAudit::record('campaign.customer_lookup', $actor, ['term_length' => mb_strlen($term), 'results' => $customers->count()], $actor);

        return response()->json($customers->map(fn (Customer $customer): array => [
            'uuid' => $customer->uuid,
            'name' => $customer->name,
            'email' => $this->maskEmail($customer->email),
        ]));
    }

    /**
     * Stop a campaign that has not started sending.
     *
     * Distinct from deleting it: the record stays, showing that it was pulled
     * and by whom, which the audit trail then carries.
     */
    public function cancel(NotificationCampaign $notification): RedirectResponse
    {
        GateHelper::update(FoundationEntity::Notifications);

        abort_unless(
            $notification->state->isCancellable(),
            422,
            'Only a draft or scheduled campaign can be cancelled.',
        );

        $notification->update([
            'state' => CampaignStateEnum::Cancelled,
            'scheduled_at' => null,
        ]);

        Toast::success('Campaign cancelled. It will not be sent.');

        return back();
    }

    public function destroy(NotificationCampaign $notification): RedirectResponse
    {
        GateHelper::delete(FoundationEntity::Notifications);

        $notification->delete();

        Toast::success('Campaign deleted successfully.');

        return back();
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        GateHelper::delete(FoundationEntity::Notifications);

        $deleted = $this->deleteSelected($request, NotificationCampaign::class);

        Toast::success("{$deleted} campaign(s) deleted successfully.");

        return back();
    }

    public function export(Request $request): BinaryFileResponse|StreamedResponse
    {
        GateHelper::read(FoundationEntity::Notifications);

        $columns = [
            'title' => 'Title',
            'audience' => 'Audience',
            'category' => 'Category',
            'state' => 'State',
            'recipients_count' => 'Users',
            'sent_count' => 'Sent',
            'failed_count' => 'Failed',
            'scheduled_at' => 'Scheduled At',
            'sent_at' => 'Sent At',
        ];

        return $request->query('format') === 'xlsx'
            ? $this->campaignsTable()->toXlsx('campaigns', $columns)
            : $this->campaignsTable()->toCsv('campaigns', $columns);
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    private function campaignsTable(): DataTable
    {
        return $this->dataTable(NotificationCampaign::query()->with('creator'))
            ->allowedFilters([
                AllowedFilter::partial('title'),
                AllowedFilter::exact('state'),
                AllowedFilter::exact('audience'),
                AllowedFilter::exact('category'),
            ])
            ->dateRangeFilter('created_at')
            ->globalSearch(['title', 'body'])
            ->allowedSorts(['title', 'state', 'sent_count', 'failed_count', 'scheduled_at', 'sent_at', 'created_at'])
            ->defaultSort('-id')
            ->transform(fn (NotificationCampaign $campaign): array => [
                ...$campaign->toArray(),
                'created_by_name' => $campaign->creator?->name,
            ]);
    }

    /**
     * Dropdown data for the compose page, kept server-side so the options always
     * match what the validator accepts.
     *
     * @return array<string, mixed>
     */
    private function composerOptions(): array
    {
        return [
            'roles' => Role::query()
                ->orderBy('name')
                ->get(['name'])
                ->map(fn (Role $role): array => ['label' => $role->name, 'value' => $role->name])
                ->all(),
            'platforms' => DevicePlatformEnum::options(),
            'locales' => array_map(
                static fn (string $locale): array => ['label' => $locale, 'value' => $locale],
                (array) config('app.locales'),
            ),
            'audiences' => CampaignAudienceEnum::options(),
            'channels' => CampaignChannelEnum::options(),
            'categories' => NotificationCategoryEnum::options(),
            'appVersions' => UserDevice::query()
                ->whereNotNull('app_version')
                ->distinct()
                ->orderBy('app_version')
                ->pluck('app_version')
                ->all(),
        ];
    }

    /**
     * Normalise and promote a channel's own fields.
     *
     * Three kinds of file hide in `content`, so uploads need moving out of the
     * temporary area or the 24-hour prune takes them.
     *
     * The images pasted INTO the rich-text body are the subtle one: they are
     * referenced only from inside the HTML, so without their own pass the email
     * arrives with broken images a day later.
     *
     * @param  array<string, array<string, mixed>>  $content
     * @return array<string, array<string, mixed>>
     */
    private function prepareContent(array $content, int $userId): array
    {
        foreach ($content as $channel => $values) {
            if (isset($values['image'])) {
                // Public: FCM fetches this URL itself, and the composer previews it.
                $content[$channel]['image'] = FileHelper::promoteToPublic(
                    $values['image'], 'image', $userId,
                );
            }

            if (isset($values['attachments']) && is_array($values['attachments'])) {
                // Private: an attachment is delivered as bytes inside the email,
                // so it never needs a public URL — and a price list or contract
                // must not be readable by anyone who guesses its path.
                $content[$channel]['attachments'] = FileHelper::promoteMany(
                    $values['attachments'], 'attachment', $userId,
                    (string) config('uploads.private_disk', 'local'),
                );
            }

            if (isset($values['data']) && is_array($values['data'])) {
                $content[$channel]['data'] = $this->normaliseData($values['data']);
            }

            if (isset($values['html']) && is_string($values['html'])) {
                // Public: these are rendered by the recipient's mail client,
                // which cannot present a signed, expiring URL.
                $content[$channel]['html'] = FileHelper::promoteImagesInHtml(
                    $values['html'], 'editor', $userId,
                );
            }
        }

        return $content;
    }

    /**
     * Flatten the repeater's [{key, value}] rows into the string map FCM wants.
     *
     * @param  array<int, array{key?: string, value?: string}>  $rows
     * @return array<string, string>
     */
    private function normaliseData(array $rows): array
    {
        $data = [];

        foreach ($rows as $row) {
            $key = mb_trim((string) ($row['key'] ?? ''));

            if ($key !== '') {
                $data[$key] = (string) ($row['value'] ?? '');
            }
        }

        return $data;
    }
}
