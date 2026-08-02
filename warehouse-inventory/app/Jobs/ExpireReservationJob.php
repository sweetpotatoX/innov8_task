<?php

namespace App\Jobs;

use App\Contracts\InventoryServiceInterface;
use App\Exceptions\InvalidReservationException;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExpireReservationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 5;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $reservationId) {}

    /**
     * Execute the job.
     */
    public function handle(InventoryServiceInterface $inventoryService): void
    {
        $reservation = Reservation::find($this->reservationId);
        if (! $reservation || $reservation->status !== 'active') {
            return;
        }

        // Guard: If expires_at is still in the future (e.g. running under sync queue driver), do not expire yet
        if ($reservation->expires_at && $reservation->expires_at->isFuture()) {
            return;
        }

        try {
            $inventoryService->expireReservation($this->reservationId);
        } catch (InvalidReservationException $e) {
            // The reservation left the 'active' state between the check above and the
            // locked read inside the action — nothing left to expire.
            Log::info("Reservation #{$this->reservationId} was no longer active when expiring: {$e->getMessage()}");

            return;
        }

        Log::info("ExpireReservationJob processed successfully for Reservation #{$this->reservationId}");
    }
}
