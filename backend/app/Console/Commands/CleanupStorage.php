<?php

namespace App\Console\Commands;

use App\Models\Ad;
use App\Models\AdMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupStorage extends Command
{
    protected $signature = 'app:cleanup-storage {--dry-run : Samo prikaži šta bi bilo obrisano}';
    protected $description = 'Briše orphan direktorijume i fajlove iz storage/ads (oglasi/media koji više ne postoje u bazi)';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $dryRun = $this->option('dry-run');

        if (!$disk->exists('ads')) {
            $this->info('Direktorijum ads/ ne postoji — ništa za čišćenje.');
            return self::SUCCESS;
        }

        $directories  = $disk->directories('ads');
        $existingIds  = Ad::pluck('id')->all();
        $deletedDirs  = 0;
        $deletedFiles = 0;

        foreach ($directories as $dir) {
            $id = (int) basename($dir);

            // Slučaj 1: ad više ne postoji → obriši ceo direktorijum
            if (!in_array($id, $existingIds, true)) {
                if ($dryRun) {
                    $this->line("[dry-run] Direktorijum: {$dir}");
                } else {
                    $disk->deleteDirectory($dir);
                    $this->line("Obrisan direktorijum: {$dir}");
                }
                $deletedDirs++;
                continue;
            }

            // Slučaj 2: ad postoji, proveri orphan fajlove unutar
            $files            = $disk->files($dir);
            $registeredPaths  = AdMedia::where('ad_id', $id)->pluck('path')->all();

            foreach ($files as $file) {
                if (!in_array($file, $registeredPaths, true)) {
                    if ($dryRun) {
                        $this->line("[dry-run] Fajl: {$file}");
                    } else {
                        $disk->delete($file);
                        $this->line("Obrisan fajl: {$file}");
                    }
                    $deletedFiles++;
                }
            }
        }

        $total = $deletedDirs + $deletedFiles;

        if ($total === 0) {
            $this->info('Nema orphan fajlova ni direktorijuma.');
        } else {
            $verb = $dryRun ? 'bilo bi obrisano' : 'obrisano';
            $this->info("Ukupno {$verb}: {$deletedDirs} direktorijuma + {$deletedFiles} fajlova.");
        }

        return self::SUCCESS;
    }
}
