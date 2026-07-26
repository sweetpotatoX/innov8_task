# AI Usage & Engineering Decisions

This document details how AI assistance (Antigravity AI Assistant) was utilized during the design, development, and testing of the Inventory Reservation Engine, distinguishing between AI-assisted boilerplate generation and manual architectural decision-making.

---

## 1. How AI Was Utilized

AI was leveraged as a pair programmer for specific tasks to accelerate development speed while maintaining full human oversight over architecture, data integrity, and business logic:

1. **Boilerplate & Stub Generation:**
   - Generating standard Laravel migration files, model definitions, Eloquent factories, and seeders.
   - Scaffold stubs for action classes, custom exceptions, interface contracts, queued jobs, and Artisan console commands.

2. **Test Scenario Generation:**
   - Drafting Pest feature test skeletons and assertion structures based on specified edge cases.

3. **Refactoring & Code Review:**
   - Reviewing query locking syntax and verifying foreign key relationships.

---

## 2. Breakdown: Generated vs. Manually Designed

| Component | Level of AI Usage | Human Engineering & Decision Making |
|-----------|-------------------|-------------------------------------|
| **Database Schema** | Generated migrations after design | Designed the `total_quantity` vs `reserved_quantity` columns, movement types, polymorphic movement reference links, and status enums. |
| **Concurrency Control** | Implementation assistance | Selected **Pessimistic Locking (`lockForUpdate`)** over optimistic locking, designed the **ascending ID sorting deadlock prevention algorithm** for multi-row locks. |
| **Service Layer Architecture** | Scaffold stubs | Designed the Action Pattern (SRP) wrapped by `InventoryService` (Orchestrator) bound to `InventoryServiceInterface` (DIP). |
| **Audit Logging Strategy** | Syntax generation | Mandated dual-logging: `inventory_movements` for quantity deltas and `reservation_history` for status state transitions. |
| **Async Shipment Pipeline** | Job & command stubs | Designed the double-idempotency check pattern, carrier exception classification (`PermanentShippingFailureException` vs `ShippingTimeoutException`), and exponential backoff configuration. |
| **Test Suites** | Test structure & helpers | Formulated all 48 test scenarios covering edge cases, race conditions, rollbacks, expired reservation sweeps, and mock carrier behavior. |

---

## 3. Core Engineering Decisions Personally Made

1. **Pessimistic Locking (`lockForUpdate()`) over Optimistic Locking:**
   - **Reasoning:** In warehouse inventory management, overselling must be guaranteed impossible. Pessimistic row locking ensures that once a reservation transaction begins, no concurrent query can read a stale available stock count.

2. **Ascending ID Sorting for Deadlock Prevention:**
   - **Reasoning:** Operations that touch multiple inventory records (such as `ConfirmShipmentAction` and `TransferInventoryAction`) sort all involved inventory IDs in ascending numeric order before requesting locks (`whereIn('id', $ids)->orderBy('id')->lockForUpdate()`). This eliminates cross-lock deadlocks when concurrent processes target overlapping inventory items.

3. **Explicit Dual Audit Trail:**
   - **Reasoning:** Instead of relying solely on current inventory balances, every single stock allocation or movement records an `InventoryMovement` (quantum shift) and `ReservationHistory` (status shift). This provides complete auditability for warehouse accounting and debugging.

4. **Transient vs. Permanent Failure Handling in Queues:**
   - **Reasoning:** Carrier integrations experience two distinct failure modes: transient network timeouts (which should be retried automatically with exponential backoff `[30, 120, 600]`) and permanent validation errors (such as invalid delivery addresses, which should fail immediately without wasting queue retries).

5. **Double Idempotency in Queued Jobs:**
   - **Reasoning:** Queued jobs check `shipment.status` before invoking external APIs and re-verify it under a DB pessimistic lock inside `DB::transaction()`. If a job is executed twice (e.g. queue worker crash or duplicate webhook), inventory is never double-deducted.

---

## 4. Architectural Trade-offs & Limitations

1. **Pessimistic Locking vs. Throughput:**
   - *Trade-off:* Pessimistic locks hold database rows during transactions, slightly lowering throughput under extreme concurrent write bursts compared to atomic SQL queries or optimistic locking.
   - *Justification:* Absolute correctness and prevention of overselling is far more important in ERP/warehouse inventory systems than ultra-high throughput.

2. **Service Layer Indirection:**
   - *Trade-off:* `InventoryService` delegates each method to a single Action class, introducing one extra layer of call indirection.
   - *Justification:* Adheres strictly to the Single Responsibility Principle (SRP) and Dependency Inversion Principle (DIP), ensuring individual operations are easily unit tested and isolated.

3. **Single Process Sequential Concurrency Testing:**
   - *Trade-off:* PHPUnit/Pest runs in a single PHP process and simulates concurrent lock contention sequentially.
   - *Justification:* Real parallel HTTP concurrency stress testing requires external tools like Apache Bench (`ab`) or multi-process CLI runners, which are documented in `TESTING.md`.

---

## 5. Differentiating Features of This Implementation

- **100% Test Pass Rate:** 48 comprehensive tests with 117 assertions running in 2.58 seconds against a real MySQL instance.
- **Clean Architecture:** Strict adherence to SOLID principles, interfaces, and action classes.
- **Production-Ready Queue Pipeline:** Idempotent job handling, exponential backoffs, and custom carrier exception handling.
- **Automated Expiration Cleanup:** Console command to sweep and release expired reservations safely with audit history.
