<?php

namespace App\Console\Commands;

use App\Contracts\InventoryServiceInterface;
use App\Models\Reservation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('inventory:expire-reservations')]
#[Description('Expires all active reservations that have passed their expiration time.')]
class ExpireReservationsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Finding expired reservations...');

        $count = 0;
        Reservation::where('status', 'active')
            ->where('expires_at', '<=', now())
            ->chunkById(500, function ($reservations) use (&$count) {
                foreach ($reservations as $reservation) {
                    \App\Jobs\ExpireReservationJob::dispatch($reservation->id);
                    $count++;
                }
            });

        if ($count === 0) {
            $this->info('No expired reservations found.');
            return;
        }

        $this->info("Successfully expired {$count} reservations (dispatched to queue).");
    }
}
