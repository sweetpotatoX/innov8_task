<?php

namespace App\Actions;

use App\Actions\Concerns\FreesReservedStock;
use App\Exceptions\InvalidReservationException;

/**
 * Expires a reservation, freeing the reserved stock.
 * Similar to ReleaseReservationAction, but records an 'expire' movement
 * and an 'expired' status.
 */
class ExpireReservationAction
{
    use FreesReservedStock;

    /**
     * Execute the expiration.
     *
     * @throws InvalidReservationException
     */
    public function execute(int $reservationId): void
    {
        $this->freeReservedStock($reservationId, 'expired', 'expire');
    }
}
