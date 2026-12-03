<?php

namespace App\Console\Commands;

use App\Models\UserLocation;
use Illuminate\Console\Command;

class LocationsPrune extends Command
{
    protected $signature = 'locations:prune {--days=30 : Delete location history older than this many days}';

    protected $description = 'Delete old location history';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $deleted = UserLocation::where('recorded_at', '<', $cutoff)->delete();

        $this->components->info("Deleted {$deleted} old location record(s).");

        return self::SUCCESS;
    }
}
