<?php

namespace App\Console\Commands;

use App\Models\Event;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('events:purge-trashed-events')]
#[Description('Permanently delete events have been soft-deleted for more than one month')]
class PurgeTrashedEvent extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $deletedCount = 0;

        Event::onlyTrashed()
            ->where('deleted_at', '<=', now()->subMonth())
            ->whereDoesntHave('orders')
            ->chunkById(100, function ($events) use (&$deletedCount) {
                foreach ($events as $event) {
                    DB::transaction(function () use ($event) {
                        $event->ticketTypes()->delete();
                        $event->forceDelete();
                    });

                    $deletedCount++;
                }
            });

        $skipped = Event::onlyTrashed()
            ->where('deleted_at', '<=', now()->subMonth())
            ->whereHas('orders')
            ->count();

        $this->info("Successfully deleted {$deletedCount} events permanently.");

        if ($skipped > 0) {
            $this->warn("{$skipped} events were kept because they have orders.");
        }

        return self::SUCCESS;
    }
}
