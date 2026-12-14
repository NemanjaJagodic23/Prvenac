<?php

namespace App\Services;

use App\Repositories\AdMediaRepository;
use App\Repositories\AdRepository;
use Illuminate\Support\Facades\Storage;

/**
 * Finds and deletes files in storage/ads that no ad or media record points to.
 */
class StorageCleanupService
{
    public function __construct(
        private readonly AdRepository $ads,
        private readonly AdMediaRepository $media,
    ) {
    }

    /**
     * Orphan directories (the ad no longer exists) and orphan files (the ad exists,
     * but no media record points to the file).
     *
     * @return array{exists: bool, directories: list<string>, files: list<string>}  exists = false if there is no ads/ directory
     */
    public function findOrphans(): array
    {
        $disk = Storage::disk('public');

        if (!$disk->exists('ads')) {
            return ['exists' => false, 'directories' => [], 'files' => []];
        }

        $existingIds = $this->ads->allIds();
        $directories = [];
        $files       = [];

        foreach ($disk->directories('ads') as $dir) {
            $id = (int) basename($dir);

            // Case 1: the ad no longer exists → the whole directory goes
            if (!in_array($id, $existingIds, true)) {
                $directories[] = $dir;
                continue;
            }

            // Case 2: the ad exists, check for orphan files inside it
            $registeredPaths = $this->media->pathsForAd($id);
            foreach ($disk->files($dir) as $file) {
                if (!in_array($file, $registeredPaths, true)) {
                    $files[] = $file;
                }
            }
        }

        return ['exists' => true, 'directories' => $directories, 'files' => $files];
    }

    /**
     * Deletes a directory from the public disk.
     *
     * @param  string  $directory
     * @return void
     */
    public function deleteDirectory(string $directory): void
    {
        Storage::disk('public')->deleteDirectory($directory);
    }

    /**
     * Deletes a file from the public disk.
     *
     * @param  string  $file
     * @return void
     */
    public function deleteFile(string $file): void
    {
        Storage::disk('public')->delete($file);
    }
}
