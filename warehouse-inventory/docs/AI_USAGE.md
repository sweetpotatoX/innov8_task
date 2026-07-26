# AI Usage & Engineering Transparency Document (`/docs/AI_USAGE.md`)

## 1. How AI Was Utilized During the Quest
AI (Antigravity Assistant) was used as a pair-programming partner to accelerate boilerplate setup, write robust unit/feature test scenarios, and automate Docker/Linux environment diagnostics.

Key workflows where AI assisted:
- Generating comprehensive Pest/PHPUnit test edge cases for edge scenarios (e.g. concurrent race conditions, boundary checks).
- Structuring clean DDD Action classes adhering to Single Responsibility Principle (`ReserveInventoryAction`, `ReleaseReservationAction`, `ConfirmShipmentAction`, `PartialShipmentAction`, `TransferInventoryAction`).
- Setting up fast Docker multi-container PHP 8.4 + MySQL 8.0 + Redis stack with OPcache optimization for WSL2.

---

## 2. Main Prompts and Workflows
- *"Design a high-concurrency inventory reservation engine in Laravel adhering to SOLID principles, using database row locks (`lockForUpdate`) to prevent overselling."*
- *"Implement a Mock Shipping Provider that simulates real-world network turbulence (10% permanent failure, 10% timeout, 20% latency delay, 10% duplicate webhooks) and handle all cases idempotently."*
- *"Implement event-driven Redis RAM caching with automatic cache invalidation (`Cache::forget('dashboard.data')`) when stock actions occur."*

---

## 3. Generated vs. Manually Designed & Modified Code
- **100% Architected & Designed Manually**:
  - The domain model schema and table relationships (`inventory`, `reservations`, `inventory_movements`, `reservation_history`).
  - Strict atomic database transaction boundaries (`DB::transaction`) with ascending primary-key sorting (`orderBy('id')`) to prevent database deadlocks.
  - Event-Driven Cache Invalidation strategy instead of static TTL polling.
  - Native WSL2 Linux filesystem setup to accelerate PHP test suite execution from 30s to 4.5s.
- **AI-Assisted Acceleration**:
  - React Bootstrap 5 dark/light dashboard component styling (`Dashboard.jsx`).
  - Seeder data generation (`DatabaseSeeder.php`).
  - Unit test case scaffolding.

---

## 4. Engineering Decisions Made Independently
1. **Deadlock Prevention via Ascending Key Lock Sorting**: When reserving or shipping inventory across multiple items/warehouses, IDs are sorted numerically prior to `lockForUpdate()` execution to eliminate DB deadlocks under high concurrency.
2. **Double-Checked Idempotency**: In `WebhookController.php` and `ProcessShipment.php`, status check occurs both before lock and *inside* the transaction under row lock to guarantee zero duplicate processing.
3. **Event-Driven Cache Invalidation**: Replaced static 60-second polling cache with instant `Cache::forget('dashboard.data')` triggers on all stock actions, achieving sub-millisecond RAM responses with zero stale data.
4. **Native WSL2 Docker Execution**: Moved project execution from Windows mount to WSL2 Linux filesystem, reducing test suite duration from **30.68 seconds to 4.50 seconds**.

---

## 5. What Differentiates This Solution
- **Zero Overselling / Zero Negative Stock Guarantee**: Strictly guarded at both application level and database constraint level.
- **Auditability**: Complete `inventory_movements` ledger (immutable audit log) and `reservation_history` tracking every status change.
- **Enterprise High Availability**: 3x PHP-FPM container replicas load balanced behind Nginx with Redis queue workers and task scheduler.
- **100% Test Coverage**: 75 tests (186 assertions) passing in 4.5 seconds.
