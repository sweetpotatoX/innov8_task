<?php

namespace App\Console\Commands;

use App\Jobs\ProcessShipment;
use App\Models\Shipment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('inventory:process-shipments {--limit=100 : The maximum number of shipments to process}')]
#[Description('Fetch pending shipments and dispatch a queued job for each.')]
class ProcessShipmentsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $limit = (int) $this->option('limit');
        
        $this->info("Fetching up to {$limit} pending shipments...");

        $pendingShipments = Shipment::where('status', 'pending')
            ->limit($limit)
            ->get();

        if ($pendingShipments->isEmpty()) {
            $this->info('No pending shipments found.');
            return Command::SUCCESS;
        }

        $count = 0;
        foreach ($pendingShipments as $shipment) {
            ProcessShipment::dispatch($shipment->id);
            $count++;
        }

        $this->info("Successfully dispatched {$count} ProcessShipment jobs.");
        return Command::SUCCESS;
    }
}
