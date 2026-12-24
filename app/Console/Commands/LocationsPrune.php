<?php

namespace App\Console\Commands;

use App\Models\UserLocation;
use Illuminate\Console\Command;

class LocationsPrune extends Command
{
    protected $signature = 'locations:prune {--days= : Delete location history older than this many days (required)}';

    protected $description = 'Delete old location history (only when run by hand; nothing is deleted automatically)';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        if ($days < 1) {
            $this->components->error('Nothing deleted. Say how much history to keep, for example --days=365.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $deleted = UserLocation::where('recorded_at', '<', $cutoff)->delete();

        $this->components->info("Deleted {$deleted} old location record(s).");

        return self::SUCCESS;
    }
}
