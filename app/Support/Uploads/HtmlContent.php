<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use App\Models\StoredUpload;
use DOMDocument;
use DOMElement;
use DOMXPath;
use HTMLPurifier;
use HTMLPurifier_Config;
use HTMLPurifier_HTMLDefinition;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Rich-text handling: sanitising editor HTML, and promoting/reaping the staged
 * images embedded inside it.
 *
 * The editor emits `<img>` tags pointing at staged upload URLs. On save those
 * have to become permanent files and the markup rewritten to match, which is
 * why image promotion and HTML rewriting live together.
 */
final class HtmlContent
{
    /** A staged upload's URL, as `FileController::staged()` serves it. */
    private const string STAGED_URL_PATTERN = '#/files/staged/([0-9a-f-]{36})#i';

    /** Tags the rich-text editor can emit. Everything else is stripped. */
    private const string ALLOWED_HTML = 'p[style],h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],'
        .'ul,ol,li,blockquote,pre,code,hr,br,strong,b,em,i,s,u,'
        .'a[href|title|target|rel],img[src|alt|title|width|height],'
        .'table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],'
        .'mark,sub,sup,span[style]';

    /**
     * Strip everything from editor HTML that is not on the allowlist.
     *
     * The rich-text body is stored raw and rendered with `dangerouslySetInnerHTML`,
     * so without this any author could run script in every viewer's session.
     * Applied on WRITE, so what is persisted is already safe and no render site
     * has to remember to sanitize.
     */
    public static function sanitizeHtml(?string $html): string
    {
        $value = $html !== null ? mb_trim($html) : '';

        if ($value === '') {
            return '';
        }

        return self::purifier()->purify($value);
    }

    /**
     * Promote every staged image embedded in editor HTML to its permanent home,
     * rewrite each `src` to the resulting URL, and sanitize the result.
     *
     * Only `src`s carrying a UUID staging token that resolves to a DB-tracked,
     * owner-scoped {@see TemporaryFile} are moved; arbitrary or external URLs
     * are left for the sanitizer to judge, so this cannot be used to move
     * unrelated files.
     *
     * @param  string|array<int, string>|null  $disks
     */
    public static function promoteImagesInHtml(?string $html, string $type, ?int $userId = null, string|array|null $disks = null): string
    {
        $disks ??= config('uploads.public_disk', 'public');

        self::assertPublicDestination($disks);

        $value = $html !== null ? mb_trim($html) : '';

        if ($value === '') {
            return '';
        }

        if (preg_match(self::STAGED_URL_PATTERN, $value) !== 1) {
            return self::sanitizeHtml($value);
        }

        $dom = new DOMDocument();
        $previousState = libxml_use_internal_errors(true);

        try {
            $dom->loadHTML('<?xml encoding="utf-8" ?>'.$value, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousState);
        }

        // The encoding hint survives as a processing instruction that saveHTML() would print and the purifier escapes into text.
        foreach (iterator_to_array($dom->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $dom->removeChild($node);
            }
        }

        foreach (new DOMXPath($dom)->query('//img[@src]') as $imageNode) {
            if (! $imageNode instanceof DOMElement) {
                continue;
            }

            // Require a UUID token so a `src` can never smuggle a traversal path.
            if (preg_match(self::STAGED_URL_PATTERN, $imageNode->getAttribute('src'), $matches) !== 1) {
                continue;
            }

            $promoted = FileStore::promote($matches[1], $type, $userId, $disks);

            if (is_string($promoted)) {
                $imageNode->setAttribute('src', (string) FileStore::url($promoted));
            }
        }

        return self::sanitizeHtml($dom->saveHTML() ?: $value);
    }

    /**
     * Delete permanent editor images that were in $previousHtml but no longer
     * appear in $currentHtml.
     *
     * Scoped two ways: to files under `uploads/{type}/`, and to uploads this
     * user actually promoted. Without the ownership scope, an author could
     * paste another user's image URL into their own body, save, then remove it —
     * and delete a file belonging to someone else.
     */
    public static function deleteRemovedPromotedImages(?string $previousHtml, ?string $currentHtml, string $type, ?int $userId = null): void
    {
        $folder = 'uploads/'.UploadType::make($type)->folder().'/';
        $previous = self::imageReferencesIn($previousHtml, $folder);
        $current = self::imageReferencesIn($currentHtml, $folder);

        foreach (array_diff($previous, $current) as $reference) {
            $owned = StoredUpload::query()
                ->where('reference', $reference)
                ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
                ->exists();

            if ($owned) {
                FileStore::delete($reference);
            }
        }
    }

    /**
     * The stored references of `<img>` elements whose file sits under $folder.
     *
     * @return array<int, string>
     */
    private static function imageReferencesIn(?string $html, string $folder): array
    {
        if ($html === null || $html === '') {
            return [];
        }

        if (preg_match_all('/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $html, $matches) === false) {
            return [];
        }

        $references = [];

        foreach ($matches[1] as $source) {
            $file = StoredFile::parse(html_entity_decode($source));

            if ($file instanceof StoredFile && str_starts_with($file->path, $folder)) {
                $references[] = $file->reference();
            }
        }

        return array_values(array_unique($references));
    }

    private static function purifier(): HTMLPurifier
    {
        static $purifier = null;

        if ($purifier instanceof HTMLPurifier) {
            return $purifier;
        }

        $cachePath = storage_path('app/purifier');
        File::ensureDirectoryExists($cachePath);

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', self::ALLOWED_HTML);
        // Tiptap expresses alignment, colour and highlight as inline styles.
        $config->set('CSS.AllowedProperties', ['text-align', 'color', 'background-color']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.AllowedRel', ['noopener', 'noreferrer', 'nofollow']);
        $config->set('Cache.SerializerPath', $cachePath);
        $config->set('AutoFormat.RemoveEmpty', false);
        // HTMLPurifier validates against HTML 4.01, which has no <mark>. Tiptap's
        // highlight mark emits one, so teach the definition about it rather than
        // silently dropping every highlight an author applies.
        $config->set('HTML.DefinitionID', 'app-editor-content');
        $config->set('HTML.DefinitionRev', 1);

        $definition = $config->maybeGetRawHTMLDefinition();

        if ($definition instanceof HTMLPurifier_HTMLDefinition) {
            $definition->addElement('mark', 'Inline', 'Inline', 'Common');
        }

        return $purifier = new HTMLPurifier($config);
    }

    /**
     * Editor images are rewritten to a resolved URL and persisted in the body, so
     * a private destination bakes a ~30-minute signed URL into stored content:
     * every image 404s once it expires, and `StoredFile::fromUrl()` only walks
     * public disks, so the reaper silently stops finding them too. Fail loudly
     * instead of writing content that breaks later.
     *
     * @param  string|array<int, string>  $disks
     */
    private static function assertPublicDestination(string|array $disks): void
    {
        foreach ((array) $disks as $disk) {
            if (! StoredFile::isPublicDisk((string) $disk)) {
                throw new InvalidArgumentException(
                    "Editor images must be promoted to a public disk; [{$disk}] is private and its URL expires."
                );
            }
        }
    }
}
