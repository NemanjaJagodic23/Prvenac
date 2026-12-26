<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes expired entries from the database cache table.
 *
 * Laravel's database cache removes an expired entry only when the same key is read again,
 * so keys that are never read again (e.g. the 30-minute "this visitor already viewed this ad"
 * keys of AdStatsService) would stay in the table forever.
 */
class PruneExpiredCache extends Command
{
    protected $signature = 'cache:prune-expired';

    protected $description = 'Delete expired entries from the database cache table';

    /**
     * @return int
     */
    public function handle(): int
    {
        $store = config('cache.default');

        if (config("cache.stores.{$store}.driver") !== 'database') {
            $this->info("The cache store \"{$store}\" is not the database store; nothing to prune.");

            return self::SUCCESS;
        }

        $table   = config("cache.stores.{$store}.table", 'cache');
        $deleted = DB::connection(config("cache.stores.{$store}.connection"))
            ->table($table)
            ->where('expiration', '<=', time())
            ->delete();

        $this->info("Deleted {$deleted} expired cache entries.");

        return self::SUCCESS;
    }
}
