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
    public function handle(InventoryServiceInterface $inventoryService)
    {
        $this->info('Finding expired reservations...');

        $expiredReservations = Reservation::where('status', 'active')
            ->where('expires_at', '<=', now())
            ->get();

        if ($expiredReservations->isEmpty()) {
            $this->info('No expired reservations found.');
            return;
        }

        $count = 0;
        foreach ($expiredReservations as $reservation) {
            try {
                $inventoryService->expireReservation($reservation->id);
                $count++;
            } catch (\Exception $e) {
                $this->error("Failed to expire reservation #{$reservation->id}: " . $e->getMessage());
            }
        }

        $this->info("Successfully expired {$count} reservations.");
    }
}
