<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\TemporaryFile;
use App\Support\Uploads\ImageProcessor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;

#[Signature('app:prune-temporary-files')]
#[Description('Delete temporary uploads (and their on-disk folders) older than the configured window.')]
final class PruneTemporaryFiles extends Command
{
    public function handle(): int
    {
        $hours = (int) config('uploads.prune_after_hours', 24);
        $disk = Storage::disk((string) config('uploads.temp_disk', 'local'));
        $cutoff = now()->subHours($hours);

        $pruned = 0;

        TemporaryFile::query()
            ->where('created_at', '<', $cutoff)
            ->lazyById()
            ->each(function (TemporaryFile $temporary) use ($disk, &$pruned): void {
                $disk->deleteDirectory($temporary->temporaryDirectory());
                $temporary->delete();
                $pruned++;
            });

        $this->info("Pruned {$pruned} orphaned temporary file(s) older than {$hours}h.");

        $this->info('Pruned '.$this->pruneStripFiles().' orphaned image-strip file(s) older than 1h.');

        return self::SUCCESS;
    }

    /**
     * A fatal error (out of memory) inside ImageProcessor skips its `finally`, leaving
     * its temp file beside the image: in the PHP upload directory for a request file,
     * under `uploads/` on a local disk for a stored one. The shared temp directory is
     * not walked below its top level.
     */
    private function pruneStripFiles(): int
    {
        $cutoff = now()->subHour()->getTimestamp();
        $pruned = 0;
        $uploadDirectory = ini_get('upload_tmp_dir') ?: sys_get_temp_dir();
        $directories = [$uploadDirectory => 0];

        foreach (array_unique(array_map(strval(...), [
            config('uploads.temp_disk'), config('uploads.default_disk'), config('uploads.private_disk'), config('uploads.public_disk'),
        ])) as $name) {
            if (config("filesystems.disks.{$name}.driver") === 'local') {
                $directories[Storage::disk($name)->path('uploads')] = null;
            }
        }

        foreach ($directories as $directory => $depth) {
            if (! is_dir($directory)) {
                continue;
            }

            $finder = Finder::create()->files()->ignoreDotFiles(false)->in($directory)->name(ImageProcessor::TEMPORARY_PREFIX.'*');

            foreach ($depth === null ? $finder : $finder->depth($depth) as $file) {
                if ($file->getMTime() < $cutoff && File::delete($file->getPathname())) {
                    $pruned++;
                }
            }
        }

        return $pruned;
    }
}
