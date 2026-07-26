# Architecture & Design Decisions

This document records every architectural and design decision made during the development of the Inventory Reservation Engine. It serves as a living reference for reviewers and future contributors.

---

## Table of Contents

1. [Tech Stack](#1-tech-stack)
2. [Database Schema Design](#2-database-schema-design)
3. [Inventory Modeling Strategy](#3-inventory-modeling-strategy)
4. [Reservation Strategy](#4-reservation-strategy)
5. [Service Layer Architecture](#5-service-layer-architecture)
6. [Concurrency Handling](#6-concurrency-handling)
7. [Exception Strategy](#7-exception-strategy)
8. [Async Shipment Processing Architecture](#8-async-shipment-processing-architecture)
9. [Queue Configuration & Failure Classification](#9-queue-configuration--failure-classification)
10. [Automated Expiration Cleanup](#10-automated-expiration-cleanup)
11. [Testing Strategy](#11-testing-strategy)

---

## 1. Tech Stack

| Component | Choice | Rationale |
|-----------|--------|-----------|
| Framework | Laravel 13 (PHP 8.3) | Modern PHP framework with built-in ORM, migrations, queue, and testing support. |
| Database | MySQL | ACID-compliant relational DB. Required for `SELECT ... FOR UPDATE` (pessimistic locking). |
| Auth | Laravel Sanctum | Token-based API authentication, lightweight alternative to Passport. |
| Testing | Pest | Expressive, Laravel-native testing framework. |
| Queue | Database driver | Simple setup, no Redis dependency. Sufficient for this project's scale. |

---

## 2. Database Schema Design

### Tables Created

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `products` | Product catalog | `sku` (unique), `price`, `is_active` |
| `warehouses` | Physical locations | `code` (unique), `address`, `is_active` |
| `inventory` | Current stock levels per product per warehouse | `total_quantity`, `reserved_quantity` |
| `orders` | Customer orders | `user_id` (nullable for guests), `status` |
| `shipments` | Shipment tracking | `order_id`, `tracking_number`, `carrier`, `status` |
| `reservations` | Active stock reservations | `product_id`, `warehouse_id`, `order_id`, `quantity`, `status`, `expires_at` |
| `inventory_movements` | Audit trail for all stock changes | `inventory_id`, `movement_type`, `quantity`, `reference_type`, `reference_id` |
| `reservation_history` | Status change log for reservations | `reservation_id`, `old_status`, `new_status` |

### Decision: No Soft Deletes

**Chosen:** Hard deletes only (no `SoftDeletes` trait on any model).

**Rationale:** In an inventory system, soft-deleted records can create ambiguity in stock calculations. If an inventory record is soft-deleted but reservations reference it, the math breaks. The `inventory_movements` table serves as the permanent audit trail instead.

### Decision: `user_id` Instead of `customer_id` on Orders

**Chosen:** `user_id` with nullable FK to `users` table, `nullOnDelete`.

**Rationale:** Reuses Laravel's built-in `users` table and authentication. Guest orders have `user_id = NULL`. Using `nullOnDelete` instead of `cascadeOnDelete` preserves order history even if a user account is deleted.

### Decision: Custom Table Names

Two models use non-standard table names:
- `Inventory` model → `inventory` table (not `inventories`)
- `ReservationHistory` model → `reservation_history` table (not `reservation_histories`)

**Rationale:** `inventory` is an uncountable noun. `reservation_history` reads more naturally as a log. Both models explicitly set `protected $table`.

---

## 3. Inventory Modeling Strategy

### Decision: Denormalized Stock Counters (Option A) + Movements for Audit

**Alternatives considered:**
- **Option A (Chosen):** `inventory` table stores `total_quantity` and `reserved_quantity` directly. `inventory_movements` table logs every change for audit.
- **Option B (Rejected):** Event-sourced approach — `inventory_movements` is the source of truth, current stock is computed by summing all movements.

**Why Option A:**
- **Performance:** Reading current stock is O(1) — a single row lookup. Option B requires summing potentially thousands of movement records per product per warehouse.
- **Simplicity:** Locking and updating a single row is straightforward. Option B requires careful aggregation queries under concurrency.
- **Auditability preserved:** The `inventory_movements` table still records every change, so we get the audit benefits of Option B without the performance cost.

**Trade-off accepted:** The `inventory` table and `inventory_movements` table could theoretically drift out of sync if a bug skips logging a movement. This is mitigated by always creating movements inside the same database transaction as the inventory update.

### Decision: `available_quantity` Is Computed, Not Stored

**Chosen:** `available = total_quantity - reserved_quantity`, computed via an Eloquent accessor (`availableQuantity` on the `Inventory` model).

**Rationale:** Storing a third column (`available_quantity`) would create redundancy and a risk of inconsistency. Two columns are the source of truth; the third is always derived.

---

## 4. Reservation Strategy

### Decision: Reservation Immediately Reduces Available Stock

**Chosen:** When a reservation is created, `inventory.reserved_quantity` is incremented atomically inside a transaction. Available stock (`total - reserved`) decreases immediately.

**Rationale:** This prevents overselling. Two users cannot both reserve the last 5 items because the second reservation will see `available = 0` after the first transaction commits.

### Decision: Reservation Lifecycle

```
┌──────────┐    reserve     ┌────────┐
│          │ ──────────────→│ active │
│ (none)   │                └────┬───┘
└──────────┘                     │
                    ┌────────────┼────────────┐
                    │            │            │
                release    confirm ship    expire
                    │            │            │
                    ▼            ▼            ▼
              ┌──────────┐ ┌───────────┐ ┌─────────┐
              │ released │ │ fulfilled │ │ expired │
              └──────────┘ └───────────┘ └─────────┘
```

- **active:** Stock is reserved, not yet shipped.
- **released:** Reservation was cancelled; stock returned to available pool.
- **fulfilled:** Stock was shipped; both `total_quantity` and `reserved_quantity` decremented.
- **expired:** Reservation timed out (via `expires_at`); stock returned to available pool.

### Decision: Reservations Reference Product + Warehouse, Not Inventory ID

**Chosen:** The `reservations` table has `product_id` and `warehouse_id` columns, not an `inventory_id` FK.

**Rationale:** This makes reservations more self-descriptive and queryable (e.g., "find all reservations for product X"). The corresponding `inventory` record is found via the compound lookup `(product_id, warehouse_id)`, which has a unique constraint.

---

## 5. Service Layer Architecture

### Decision: Action Classes + Interface + Orchestrating Service

**Alternatives considered:**
- **Option A (Rejected):** Single `InventoryService` class with all logic in one file.
- **Option B (Chosen):** Separate Action classes per operation, unified by `InventoryServiceInterface`, with `InventoryService` as a thin orchestrator.

**Structure:**

```
InventoryServiceInterface (contract)
        │
        ▼
InventoryService (orchestrator, implements interface)
   ├── delegates to → ReserveInventoryAction
   ├── delegates to → ReleaseReservationAction
   ├── delegates to → ConfirmShipmentAction
   ├── delegates to → PartialShipmentAction
   └── delegates to → TransferInventoryAction
```

**Why this approach:**
- **Single Responsibility (SRP):** Each Action file handles exactly one operation. When debugging reservation logic, you open one focused file, not a 500-line service.
- **Dependency Inversion (DIP):** Controllers and commands depend on the `InventoryServiceInterface` abstraction, not the concrete `InventoryService`. This makes the system testable (you can mock the interface) and swappable (you could replace the implementation without changing consumers).
- **Open/Closed (OCP):** Adding a new operation (e.g., `AdjustInventoryAction`) means creating a new file and adding one method to the interface/service — existing action files are untouched.

**Trade-off accepted:** The `InventoryService` itself is a thin pass-through layer with no logic. This adds one level of indirection, but it's the price of having a unified interface over multiple action classes.

### Decision: Dependency Injection via Service Container

**Chosen:** `InventoryServiceInterface` is bound to `InventoryService` in `AppServiceProvider::register()`. All consumers type-hint the interface, and Laravel resolves it automatically.

**Rationale:** Standard Laravel DI pattern. Enables easy testing via mocking, and swapping implementations (e.g., for a mock service in tests) without modifying consumer code.

---

## 6. Concurrency Handling

### Decision: Pessimistic Locking (`SELECT ... FOR UPDATE`)

**Alternatives considered:**

| Strategy | How It Works | Suitability |
|----------|-------------|-------------|
| **Pessimistic Locking (Chosen)** | `lockForUpdate()` blocks other transactions from reading/writing the locked row until the current transaction commits. | Best for write-heavy, moderate-concurrency systems like warehouse/ERP. |
| **Optimistic Locking (Rejected)** | Add a `version` column; on update, check if version matches what was read. If not, retry. | Better for high-concurrency, read-heavy systems. Adds retry complexity. |
| **Atomic Operations (Rejected)** | Single SQL query does check + update (`WHERE available >= quantity`). | Fast but limited control over error messaging and complex flows. |

**Why pessimistic locking:**

1. **Correctness guarantee:** Once a transaction locks an inventory row, no other transaction can read a stale value. Overselling is **impossible** by construction.
2. **Simplicity:** The code reads naturally — lock, check, update, commit. No retry loops, no version columns, no schema changes.
3. **Appropriate for workload:** A warehouse system has moderate concurrency (warehouse staff, not millions of users). The brief blocking introduced by row locks is negligible at this scale.
4. **MySQL InnoDB support:** InnoDB natively supports `SELECT ... FOR UPDATE` within transactions. No additional infrastructure needed.

**Deadlock prevention strategy:**

For operations that lock **multiple inventory rows** (specifically `TransferInventoryAction`, which locks source and destination warehouse rows):
- **Always acquire locks in ascending order by inventory ID.** This consistent ordering guarantees that two concurrent transfers between the same warehouses cannot deadlock each other.

```php
// Example: always lock lower ID first
$ids = [$sourceInventory->id, $destInventory->id];
sort($ids);
$locked = Inventory::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
```

**Trade-off accepted:** Under extreme concurrency, pessimistic locking can cause contention (threads wait for locks). This is acceptable for a warehouse ERP system. If this were a high-traffic e-commerce platform, optimistic locking or atomic operations would be reconsidered.

---

## 7. Exception Strategy

### Decision: Custom Domain Exceptions

**Chosen:** Four custom exception classes extending `RuntimeException`:

| Exception | When Thrown |
|-----------|------------|
| `InsufficientInventoryException` | Available stock < requested quantity during reserve or transfer. |
| `InvalidReservationException` | Attempting to release/ship a reservation that is not `active`. |
| `InvalidShipmentException` | Attempting to confirm a shipment that is not `pending`. |
| `InventoryNotFoundException` | No inventory record exists for a product+warehouse pair. |

**Why custom exceptions instead of generic ones:**
- **Granular error handling:** Controllers can catch `InsufficientInventoryException` and return a 422 with a specific message, rather than catching a generic `RuntimeException` and guessing what went wrong.
- **Self-documenting:** The interface docblocks list `@throws` annotations with specific exception types. Consumers know exactly what can fail.
- **Testable:** Tests can assert that a specific exception type is thrown (`$this->expectException(InsufficientInventoryException::class)`).

---

## 8. Async Shipment Processing Architecture

### Decision: Decoupled Queue Job (`ProcessShipment`) with Carrier Abstraction

**Alternatives considered:**
- **Synchronous HTTP execution during order placement/shipment API request:** Rejected because external carrier APIs (FedEx, DHL) can introduce network latency, timeouts, or downtime, which blocks server threads and ruins user experience.
- **Direct Database Mutation in Queue Job:** Rejected because skipping the domain service layer violates SRP and risks missing audit movement logs or race-condition overselling.

**Chosen Architecture:**
- **Command Entrypoint (`ProcessShipmentsCommand`):** Fetches pending shipments in configurable batches (default 100) and dispatches individual `ProcessShipment` jobs to the queue.
- **Queued Job (`ProcessShipment`):** Encapsulates carrier integration and stock deduction for a single shipment.
- **Carrier Interface (`ShippingProviderInterface`):** Abstracts carrier interactions (`createShipment`, `trackShipment`).
- **Mock Carrier (`MockShippingProvider`):** Bound via `AppServiceProvider`, returning realistic randomized outcomes (70% success, 10% timeout, 10% invalid address, 10% duplicate tracking) for testing resilience.

**Double-Idempotency Safeguard:**
1. **Pre-check:** Before calling the carrier API, `ProcessShipment` checks if `$shipment->status === 'pending'`. If already processed, it exits cleanly.
2. **Post-lock check:** Inside `DB::transaction()`, `ProcessShipment` executes `Shipment::where('id', $id)->lockForUpdate()` and re-verifies `status === 'pending'` before calling `InventoryService->confirmShipment()`.
3. **Result:** If a job is executed multiple times (e.g., due to duplicate webhooks or queue worker crashes), stock is **never deducted twice**.

---

## 9. Queue Configuration & Failure Classification

### Decision: Exponential Backoff & Explicit Failure Exception Classification

| Setting / Decision | Choice | Implementation | Rationale |
|--------------------|--------|----------------|-----------|
| **Retry Backoff Strategy** | Exponential `[30, 120, 600]` | `$backoff = [30, 120, 600]` in `ProcessShipment` | Wait 30s after 1st timeout, 2 minutes after 2nd, 10 minutes after 3rd. Prevents hammering an external carrier during outages while enabling recovery from transient network glitches. |
| **Worker Timeout (`retry_after`)** | `120` seconds | `'retry_after' => 120` in `config/queue.php` | Ensures Laravel queue worker does not falsely mark a running job as stuck during slow API calls. |
| **Transaction Safety (`after_commit`)** | `true` | `'after_commit' => true` in `config/queue.php` | Guarantees jobs are only pushed to the database queue after the outer DB transaction commits, preventing race conditions where a worker attempts to fetch a shipment row that hasn't committed yet. |
| **Exception Failure Classification** | `PermanentShippingFailureException` vs `ShippingTimeoutException` | Explicit try/catch in `ProcessShipment` | Permanent errors (e.g. invalid delivery address) call `$this->fail($e)` immediately to prevent wasted retries. Transient errors bubble up to trigger auto-retry with backoff. |

---

## 10. Automated Expiration Cleanup

### Decision: Scheduled Sweep via Artisan Command

**Chosen:** `ExpireReservationsCommand` (`php artisan inventory:expire-reservations`) querying active reservations past `expires_at`.

**Rationale:**
- **Isolated Expiration Action:** Delegates to `ExpireReservationAction`, keeping `ReleaseReservationAction` distinct for user-initiated cancellations.
- **Audit Consistency:** Logs an `expire` movement type in `inventory_movements` and a status change (`active` → `expired`) in `reservation_history`.
- **Scheduled Safety:** Designed to be run periodically via Laravel Task Scheduler (`$schedule->command('inventory:expire-reservations')->everyMinute()`).

---

## 11. Testing Strategy

### Decision: Comprehensive Feature Testing on MySQL Engine

**Testing Documents Reference:**
- [TESTING.md](TESTING.md) — Complete breakdown of the 41 Core Inventory Engine test cases.
- [PHASE3_SHIPMENT_PROCESSING.md](PHASE3_SHIPMENT_PROCESSING.md) — Complete breakdown of the 7 Async Shipment Processing test cases.

**Summary:** 48/48 tests passing (100% pass rate) with 117 assertions across 6 test suites.

---

*This document serves as the complete architectural record for the Inventory Reservation Engine project.*
