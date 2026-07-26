# Phase 3: Shipment Processing & Mock Provider

This document details the implementation of Phase 3 (3.1 to 3.5) of the Inventory Reservation Engine.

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

---

## 4. Artisan Dispatch Command (Phase 3.2)

### What was done:
- **`ProcessShipmentsCommand`**: Created an Artisan console command (`php artisan inventory:process-shipments`).
- **Batch Processing**: The command fetches pending shipments in batches (configurable via the `--limit` option, defaults to 100).
- **Job Dispatching**: It loops through the pending shipments and pushes a `ProcessShipment` job onto the queue for each one.

---

## 5. Queue Configuration & Design Decisions (Phase 3.4)

| Decision | Choice | Implementation | Rationale |
|----------|--------|----------------|-----------|
| **D1: Retry Backoff** | Exponential `[30, 120, 600]` | Set `$backoff = [30, 120, 600]` on `ProcessShipment` | Prevents hammering an external carrier when it experiences downtime. Gives exponential window to recover. |
| **D2: `retry_after`** | `120` seconds | Set `'retry_after' => 120` in `config/queue.php` | Ensures Laravel queue worker does not falsely mark a running job as stuck during slow API calls. |
| **D3: `after_commit`** | `true` | Set `'after_commit' => true` in `config/queue.php` | Guarantees jobs are only pushed to the queue after the outer DB transaction commits, avoiding race conditions. |
| **D4: Testing Mock Strategy** | Hybrid (Fake + Mockery) | Created `tests/Fakes/FakeShippingProvider.php` and used Mockery for exception throwing | Combines reusable fake provider logic for happy paths with explicit exception mocks for failure paths. |
| **D5: Command Testing** | Full Coverage | Created test cases for `inventory:process-shipments` dispatching | Ensures the batch command-to-job queue dispatching works reliably. |

---

## 6. Testing Results (Phase 3.5)

```text
PASS  Tests\Feature\ProcessShipmentTest
  ✓ it processes a pending shipment successfully with FakeShippingProvider
  ✓ it handles permanent shipping failure without retrying and marks shipment failed
  ✓ it handles transient shipping timeout and lets exception bubble up for retry
  ✓ it is idempotent when executed multiple times on the same shipment
  ✓ it handles non-existent shipment ID gracefully
  ✓ it dispatches ProcessShipment jobs for all pending shipments
  ✓ it handles process shipments command when no pending shipments exist
```

**Full Suite Verification:** 48 / 48 Tests Passed (100% Pass Rate across all 6 test files).
