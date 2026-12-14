<?php

namespace App\Console\Commands;

use App\Services\StorageCleanupService;
use Illuminate\Console\Command;

class CleanupStorage extends Command
{
    protected $signature = 'app:cleanup-storage {--dry-run : Only show what would be deleted}';
    protected $description = 'Deletes orphan directories and files from storage/ads (ads/media that no longer exist in the database)';

    /**
     * Deletes storage/ads directories of ads that no longer exist and files
     * that no AdMedia row points to. With --dry-run it only lists them.
     *
     * @param  StorageCleanupService  $cleanup
     * @return int  Command::SUCCESS
     */
    public function handle(StorageCleanupService $cleanup): int
    {
        $dryRun  = $this->option('dry-run');
        $orphans = $cleanup->findOrphans();

        if (!$orphans['exists']) {
            $this->info('The ads/ directory does not exist — nothing to clean up.');
            return self::SUCCESS;
        }

        foreach ($orphans['directories'] as $dir) {
            if ($dryRun) {
                $this->line("[dry-run] Directory: {$dir}");
            } else {
                $cleanup->deleteDirectory($dir);
                $this->line("Deleted directory: {$dir}");
            }
        }

        foreach ($orphans['files'] as $file) {
            if ($dryRun) {
                $this->line("[dry-run] File: {$file}");
            } else {
                $cleanup->deleteFile($file);
                $this->line("Deleted file: {$file}");
            }
        }

        $deletedDirs  = count($orphans['directories']);
        $deletedFiles = count($orphans['files']);

        if ($deletedDirs + $deletedFiles === 0) {
            $this->info('No orphan files or directories.');
        } else {
            $verb = $dryRun ? 'to be deleted' : 'deleted';
            $this->info("Total {$verb}: {$deletedDirs} directories + {$deletedFiles} files.");
        }

        return self::SUCCESS;
    }
}
