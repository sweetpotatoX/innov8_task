# Phase 3: Shipment Processing & Mock Provider

This document details the implementation of Phase 3.1 to 3.3 of the Inventory Reservation Engine. The goal of this phase was to establish an asynchronous shipment processing pipeline and integrate a mock external shipping provider to simulate real-world webhooks and carrier interactions.

---

## 1. Mock Shipping Provider & Interface (Phase 3.3)

### What was done:
- **`ShippingProviderInterface`**: Created a formal contract defining how the application interacts with external shipping carriers (e.g., FedEx, DHL). It requires `createShipment()` and `trackShipment()` methods.
- **`MockShippingProvider`**: Implemented the interface with randomized outcomes to simulate real-world scenarios:
  - 70% chance of success (returns a tracking number).
  - 10% chance of permanent failure (e.g., invalid address).
  - 10% chance of transient timeout (e.g., API down).
  - 10% chance of a duplicate tracking number.
- **Dependency Injection**: Bound `ShippingProviderInterface` to `MockShippingProvider` in the `AppServiceProvider`.

### Why it was done this way:
By coding against an interface (`ShippingProviderInterface`), the application is decoupled from any specific carrier's implementation details. The `MockShippingProvider` is essential for testing the resilience of the queued jobs against network failures, timeouts, and business logic errors without incurring real API costs or requiring a live network connection during development.

---

## 2. Custom Exceptions

### What was done:
- **`PermanentShippingFailureException`**: Thrown when the carrier permanently rejects the shipment (e.g., invalid destination address).
- **`ShippingTimeoutException`**: Thrown when the carrier API times out or is temporarily unavailable.

### Why it was done this way:
Explicit exception types allow the queued job to distinguish between transient network errors (which should be retried) and permanent business logic errors (which should fail immediately and notify the system).

---

## 3. Asynchronous Shipment Job (Phase 3.1)

### What was done:
- **`ProcessShipment` Job**: Created a queued job responsible for processing a single shipment.
- **Idempotency Checks**: The job checks if the shipment is still `pending` before acting. It checks again inside a database transaction with a pessimistic lock (`lockForUpdate`).
- **Transaction Safety**: The job wraps the carrier API call and the `InventoryService->confirmShipment()` call in a database transaction.
- **Error Handling**:
  - Catches `PermanentShippingFailureException` and marks the shipment as `failed` and fails the job permanently.
  - Catches `ShippingTimeoutException` and allows it to bubble up, triggering Laravel's automatic queue retry mechanism.
- **Configuration**: Set `$tries = 3` and `$backoff = 60` (seconds) to handle transient failures gracefully.

### Why it was done this way:
Processing shipments synchronously during an HTTP request is dangerous because external APIs can be slow or fail. Queued jobs provide resilience. Passing only the `$shipmentId` (instead of the full model) prevents the job from acting on stale data. The double-idempotency check ensures that if a job is accidentally dispatched twice (or retried after a false-failure), stock is never deducted twice.

---

## 4. Artisan Dispatch Command (Phase 3.2)

### What was done:
- **`ProcessShipmentsCommand`**: Created an Artisan console command (`php artisan inventory:process-shipments`).
- **Batch Processing**: The command fetches pending shipments in batches (configurable via the `--limit` option, defaults to 100).
- **Job Dispatching**: It loops through the pending shipments and pushes a `ProcessShipment` job onto the queue for each one.

### Why it was done this way:
This command acts as the bridge between the database and the queue. It can be scheduled via Laravel's Task Scheduler (Cron) to run every minute, automatically picking up new shipments and distributing the workload across multiple queue workers for high throughput.

---

## Verification Statement

All components for Phases 3.1, 3.2, and 3.3 have been created, syntactically verified, and successfully integrated into Laravel's Service Container and Queue subsystem. The architecture is now prepared for Phase 3.4 (Queue Configuration) and Phase 3.5 (Writing Tests for Shipment Processing).


# Walkthrough: Phase 3.1 to 3.3 Implementation

The shipment processing and integration layer has been fully implemented.

## What Was Accomplished

1. **Custom Exceptions (`app/Exceptions/`)**
    
    - Created PermanentShippingFailureException.php for unrecoverable shipping errors (e.g. bad addresses).
    - Created ShippingTimeoutException.php for transient connection or API timeout issues.
2. **Shipping Provider Integration (`app/Contracts/` & `app/Services/`)**
    
    - Created ShippingProviderInterface.php defining the standard carrier integration.
    - Created MockShippingProvider.php simulating:
        - 70% Success with random tracking numbers.
        - 10% Permanent Failures throwing `PermanentShippingFailureException`.
        - 10% Transient Timeouts throwing `ShippingTimeoutException`.
        - 10% Duplicate Tracking codes.
    - Bound the contract to the mock implementation in AppServiceProvider.php for clean dependency injection.
3. **Queued Shipment Job (`app/Jobs/`)**
    
    - Implemented ProcessShipment.php which accepts a shipment ID, checks status for idempotency, contacts the carrier via `ShippingProviderInterface`, runs the inventory confirmation inside an database transaction, and handles timeout retries (3 tries with 60s backoff) vs permanent failures.
4. **Artisan Command (`app/Console/Commands/`)**
    
    - Implemented ProcessShipmentsCommand.php mapped to `php artisan inventory:process-shipments {--limit=100}` which gathers pending shipments and dispatches individual queued jobs.