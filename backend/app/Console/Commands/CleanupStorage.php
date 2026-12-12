<?php

namespace App\Console\Commands;

use App\Models\Ad;
use App\Models\AdMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupStorage extends Command
{
    protected $signature = 'app:cleanup-storage {--dry-run : Only show what would be deleted}';
    protected $description = 'Deletes orphan directories and files from storage/ads (ads/media that no longer exist in the database)';

    /**
     * Deletes storage/ads directories of ads that no longer exist and files
     * that no AdMedia row points to. With --dry-run it only lists them.
     *
     * @return int  Command::SUCCESS
     */
    public function handle(): int
    {
        $disk = Storage::disk('public');
        $dryRun = $this->option('dry-run');

        if (!$disk->exists('ads')) {
            $this->info('The ads/ directory does not exist — nothing to clean up.');
            return self::SUCCESS;
        }

        $directories  = $disk->directories('ads');
        $existingIds  = Ad::pluck('id')->all();
        $deletedDirs  = 0;
        $deletedFiles = 0;

        foreach ($directories as $dir) {
            $id = (int) basename($dir);

            // Case 1: the ad no longer exists → delete the whole directory
            if (!in_array($id, $existingIds, true)) {
                if ($dryRun) {
                    $this->line("[dry-run] Directory: {$dir}");
                } else {
                    $disk->deleteDirectory($dir);
                    $this->line("Deleted directory: {$dir}");
                }
                $deletedDirs++;
                continue;
            }

            // Case 2: the ad exists, check for orphan files inside it
            $files            = $disk->files($dir);
            $registeredPaths  = AdMedia::where('ad_id', $id)->pluck('path')->all();

            foreach ($files as $file) {
                if (!in_array($file, $registeredPaths, true)) {
                    if ($dryRun) {
                        $this->line("[dry-run] File: {$file}");
                    } else {
                        $disk->delete($file);
                        $this->line("Deleted file: {$file}");
                    }
                    $deletedFiles++;
                }
            }
        }

        $total = $deletedDirs + $deletedFiles;

        if ($total === 0) {
            $this->info('No orphan files or directories.');
        } else {
            $verb = $dryRun ? 'to be deleted' : 'deleted';
            $this->info("Total {$verb}: {$deletedDirs} directories + {$deletedFiles} files.");
        }

        return self::SUCCESS;
    }
}
