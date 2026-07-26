<?php

namespace App\Jobs;

use App\Contracts\InventoryServiceInterface;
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
    public function __construct(public int $reservationId)
    {
    }

    /**
     * Execute the job.
     */
    public function handle(InventoryServiceInterface $inventoryService): void
    {
        try {
            $reservation = \App\Models\Reservation::find($this->reservationId);
            if (!$reservation || $reservation->status !== 'active') {
                return;
            }

            // Guard: If expires_at is still in the future (e.g. running under sync queue driver), do not expire yet
            if ($reservation->expires_at && $reservation->expires_at->isFuture()) {
                return;
            }

            $inventoryService->expireReservation($this->reservationId);
            Log::info("ExpireReservationJob processed successfully for Reservation #{$this->reservationId}");
        } catch (\Exception $e) {
            Log::warning("ExpireReservationJob failed for Reservation #{$this->reservationId}: {$e->getMessage()}");
        }
    }
}
