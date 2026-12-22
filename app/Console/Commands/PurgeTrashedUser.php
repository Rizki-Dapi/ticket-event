<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

#[Signature('users:purge-trashed-users')]
#[Description('Permanently delete users who have been soft-deleted for more than one month')]
class PurgeTrashedUser extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $deletedCount = 0;

        $skipped = 0;

        User::onlyTrashed()
            ->where('deleted_at', '<=', now()->subMonth())
            ->chunkById(100, function ($users) use (&$deletedCount, &$skipped) {
                foreach ($users as $user) {
                    try {
                        $user->forceDelete();
                        $deletedCount++;
                    } catch (QueryException) {
                        $skipped++;
                    }
                }
            });

        $this->info("Successfully deleted {$deletedCount} users permanently.");

        if ($skipped > 0) {
            $this->warn("{$skipped} users were kept because they still have orders or tickets.");
        }

        return self::SUCCESS;
    }
}
