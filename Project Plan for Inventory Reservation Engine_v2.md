</parameter=parameter>
<parameter=language>
markdown
</parameter=parameter>
<parameter=content>
# Project Plan: Inventory Reservation Engine

**Deadline:** Sunday, July 26, 2026  
**Start Date:** Monday, July 20, 2026  
**Total Days:** 6 days (with 4 days of focused work and 2 days buffer)  
**Tech Stack:** Laravel 8+, PHP 8+, MySQL, JavaScript, Bootstrap, jQuery, Git  
**Optional:** Docker, PHPUnit/Pest  

---

## Overview
This plan breaks down the project into phases, tasks, and subtasks. Each task is marked as:
- **[M] Manual**: Requires your engineering judgment and decision-making. AI should only be used for brainstorming or rubber-ducking, not for generating core logic.
- **[A] AI-assisted**: Safe to use AI for generating boilerplate, scaffolding, or repetitive code (e.g., migration stubs, test skeletons, service interfaces). You must review, adjust, and take ownership.
- **[H] Hybrid**: AI can help draft, but you must drive the design and validate the output.

The goal is to demonstrate your engineering judgment, so prioritize manual work for:
- Database schema design (relationships, constraints, indexes)
- Core business logic (reservation algorithm, concurrency handling)
- Architecture decisions (trade-offs, patterns, SOLID principles)
- Testing strategy (what to test and why)
- Documentation (explaining your decisions)

---

## Phase 0: Project Setup (Day 1 Morning) [M]
**Goal:** Initialize the Laravel project and foundational setup.

1. [M] Create new Laravel project: `laravel new warehouse-inventory`
2. [M] Initialize Git repository and push to GitHub/GitLab (private repo for submission)
3. [M] Configure `.env` for local MySQL database
4. [M] Install Laravel Sanctum (if needed for API) or leave as web-focused
5. [M] Set up basic authentication (optional, but helpful for testing multi-user scenarios)
6. [M] Configure queue driver (database or redis) for Horizon/simple queue
7. [M] Install Laravel Debugbar (dev) and Laravel IDE Helper (optional)
8. [M] Create initial commit: `chore: initialize Laravel project`

> **Why manual?** Project setup requires understanding of the stack and initial decisions that affect the entire project. AI can suggest commands, but you must know what you're installing and why.

---

## Phase 1: Database Design & Migrations (Day 1 Afternoon - Day 2 Morning) [H]
**Goal:** Design and implement the database schema with migrations.

### 1.1 Domain Analysis (Manual) [M]
- List entities: Product, Warehouse, Inventory (stock levels), Reservation, Order, Shipment, InventoryMovement, ReservationHistory
- Define relationships:
  - Product belongsToMany Warehouse (through Inventory)
  - Warehouse hasMany Inventory
  - Inventory hasMany Reservation (through pivot? or direct?)
  - Reservation belongsTo Product, belongsTo Warehouse, belongsTo Order (optional)
  - Order hasMany Reservation, hasMany Shipment
  - Shipment belongsTo Order
  - InventoryMovement belongsTo Product, belongsTo Warehouse, morphable? (or tied to Reservation/Shipment)
  - ReservationHistory belongsTo Reservation
- Sketch ERD on paper or using a tool (draw.io, excalidraw) – **manual**

### 1.2 Migration Creation (AI-assisted) [A]
Use AI to generate migration stubs, then **manually review and adjust**:
```bash
php artisan make:migration create_products_table
php artisan make:migration create_warehouses_table
php artisan make:migration create_inventory_table
php artisan make:migration create_reservations_table
php artisan make:migration create_orders_table
php artisan make:migration create_shipments_table
php artisan make:migration create_inventory_movements_table
php artisan make:migration create_reservation_history_table
```

### 1.3 Manual Schema Refinement [M]
For each migration, **manually define**:
- Columns (data types, nullable, defaults, unsigned)
- Indexes (especially for foreign keys and query performance)
- Foreign key constraints (with `onDelete`/`onUpdate`)
- Unique constraints (e.g., prevent duplicate reservations for same product/order?)
- Consider soft deletes? (probably not for inventory correctness)
- Consider version columns for optimistic locking? (e.g., `version` on inventory table)

**Key decisions to make manually:**
- How to model inventory: 
  - Option A: `inventory` table with `warehouse_id`, `product_id`, `quantity` (current stock)
  - Option B: `inventory_movements` as source of truth, compute stock via sum (event-sourced)
  - Choose based on performance vs. auditability. For ERP, movements-as-source-of-truth is common but heavier. We'll go with Option A for simplicity, with movements table for audit.
- Reservations: 
  - Should reservation reduce "available" stock immediately? (Yes, to prevent overselling)
  - Or keep a separate `reserved_quantity` column in inventory? We'll add `reserved_quantity` to inventory table for simplicity.
  - Or have a reservations table and compute reserved stock by summing? We'll do both: reservations table for details, and inventory table has `available` and `reserved` columns (or just `total` and compute reserved from reservations table?).
  - Let's define: 
    - `inventory` table: `total_quantity`, `reserved_quantity` (so available = total - reserved)
    - When reserving, increment `reserved_quantity` atomically.
    - When confirming shipment, decrement `total_quantity` and `reserved_quantity`.
    - When releasing reservation, decrement `reserved_quantity`.
- Orders: 
  - Simple: `id`, `customer_id` (nullable for guest), `status` (pending, reserved, picked, packed, shipped, delivered, cancelled), `created_at`, `updated_at`
- Shipments: 
  - `id`, `order_id`, `tracking_number` (nullable), `carrier`, `status` (pending, shipped, delivered, failed), `shipped_at`, `delivered_at`, `created_at`, `updated_at`
- InventoryMovement: 
  - `id`, `inventory_id` (or product_id, warehouse_id), `movement_type` (reserve, release, ship, adjust, transfer), `quantity`, `reference_type` (reservation, shipment, adjustment), `reference_id`, `created_at`
- ReservationHistory: 
  - `id`, `reservation_id`, `status` (active, released, expired, partially_fulfilled), `changed_at`, `changed_by` (optional)

### 1.4 Run Migrations and Seeders [M]
- [M] Create seeders for testing data (factories for Product, Warehouse, etc.)
- [M] Run migrations: `php artisan migrate`
- [M] Test database connections and basic queries

> **Why hybrid?** AI can generate the migration files quickly, but you must manually decide on the schema design, which is core to your engineering judgment.

---

## Phase 2: Core Inventory Reservation Logic (Day 2 Afternoon - Day 3 Morning) [M]
**Goal:** Implement the inventory service that handles reservations, releases, and shipments safely.

### 2.1 Service Layer Design [M]
- Create `app/Services/InventoryService.php` (or use actions)
- Decide on interface:
  - `reserveInventory(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation`
  - `releaseReservation(int $reservationId): void`
  - `confirmShipment(int $shipmentId): void`
  - `partialShipment(int $shipmentId, int $quantityToShip): void` (if supporting partial)
  - `transferInventory(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void` (if supporting transfer)
- **Manually write the method signatures and docblocks.**

### 2.2 Concurrency Handling [M] (Most Critical)
This is where you demonstrate judgment. For each operation:
- Use database transactions (`DB::transaction`)
- Use pessimistic locking: `Inventory::where('product_id', $productId)->where('warehouse_id', $warehouseId)->lockForUpdate()->first();`
- OR use optimistic locking with a `version` column on inventory table and retry on failure.
- **Choose one approach and justify it in ARCHITECTURE.md.**
  - Pessimistic locking: simpler, but can cause deadlocks under high concurrency.
  - Optimistic locking: better for high contention, requires retry logic.
  - Given the challenge mentions concurrent reservations, we'll go with pessimistic locking for clarity and correctness, but note the trade-off.

### 2.3 Implement Reserve Inventory [M]
```php
public function reserveInventory(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation
{
    return DB::transaction(function () use ($productId, $warehouseId, $quantity, $orderId) {
        // Lock the inventory row
        $inventory = Inventory::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->firstOrFail();

        // Check available stock: total - reserved
        $available = $inventory->total_quantity - $inventory->reserved_quantity;
        if ($available < $quantity) {
            throw new \InsufficientInventoryException("Not enough stock available.");
        }

        // Create reservation
        $reservation = Reservation::create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
            'order_id' => $orderId,
            'status' => 'active',
        ]);

        // Update reserved quantity
        $inventory->increment('reserved_quantity', $quantity);

        // Record movement
        InventoryMovement::create([
            'inventory_id' => $inventory->id,
            'movement_type' => 'reserve',
            'quantity' => $quantity,
            'reference_type' => 'Reservation',
            'reference_id' => $reservation->id,
        ]);

        return $reservation;
    });
}
```

### 2.4 Implement Release Reservation [M]
```php
public function releaseReservation(int $reservationId): void
{
    return DB::transaction(function () use ($reservationId) {
        $reservation = Reservation::with('inventory')->findOrFail($reservationId);
        if ($reservation->status !== 'active') {
            throw new \InvalidReservationException("Reservation is not active.");
        }

        // Update reservation status
        $reservation->update(['status' => 'released']);

        // Decrement reserved quantity
        $inventory = $reservation->inventory;
        $inventory->decrement('reserved_quantity', $reservation->quantity);

        // Record movement
        InventoryMovement::create([
            'inventory_id' => $inventory->id,
            'movement_type' => 'release',
            'quantity' => $reservation->quantity,
            'reference_type' => 'Reservation',
            'reference_id' => $reservation->id,
        ]);
    });
}
```

### 2.5 Implement Confirm Shipment [M]
```php
public function confirmShipment(int $shipmentId): void
{
    return DB::transaction(function () use ($shipmentId) {
        $shipment = Shipment::with('order.reservations.inventory')->findOrFail($shipmentId);
        if ($shipment->status !== 'pending') {
            throw new \InvalidShipmentException("Shipment is not pending.");
        }

        // For each reservation in the order, "ship" the reserved quantity
        foreach ($order->reservations as $reservation) {
            // Only ship if reservation is active
            if ($reservation->status === 'active') {
                // Update reservation status to shipped (or partially shipped?)
                $reservation->update(['status' => 'shipped']);

                // Decrement total and reserved quantity (since reserved stock is now shipped)
                $inventory = $reservation->inventory;
                $inventory->decrement('total_quantity', $reservation->quantity);
                $inventory->decrement('reserved_quantity', $reservation->quantity);

                // Record movement
                InventoryMovement::create([
                    'inventory_id' => $inventory->id,
                    'movement_type' => 'ship',
                    'quantity' => $reservation->quantity,
                    'reference_type' => 'Reservation',
                    'reference_id' => $reservation->id,
                ]);
            }
        }

        // Update shipment status
        $shipment->update(['status' => 'shipped', 'shipped_at' => now()]);
    });
}
```

### 2.6 Handle Partial Shipment [M] (if chosen)
- Decide: Does partial shipment reduce reservation proportionally? Or leave reservation active for remaining?
- We'll choose: partial shipment reduces the reservation quantity and creates a new reservation for the remainder? Or simply reduces the reservation and leaves it active for the rest.
- Simpler: when confirming shipment for a quantity less than reserved, reduce the reservation quantity and leave it active.
- Requires splitting reservations? Or allow reservation quantity to be updated.
- We'll add a `shipped_quantity` to reservation? Or adjust the reservation quantity and record movement for the shipped part.
- Approach: 
  - When confirming shipment for quantity Q (<= reservation quantity):
    - Decrement inventory total by Q
    - Decrement reservation reserved quantity by Q (so reservation now represents remaining reserved stock)
    - If reservation quantity becomes 0, mark as shipped; else keep active.
    - Record movement for Q.

### 2.7 Reservation Expiration [M] (if chosen)
- Decide: Do reservations expire? (e.g., after 1 hour)
- If yes, add `expires_at` to reservations table.
- Create a command to expire old reservations and release stock.
- **Manually decide and justify.**

### 2.8 Write Unit Tests for Service [M]
- Test reservation with sufficient stock
- Test reservation with insufficient stock (expect exception)
- Test concurrent reservations (use Laravel's `Illuminate\Foundation\Testing\TestCase` with `DatabaseTransactions` and simulate concurrent requests? or use locks in tests)
- Test release reservation
- Test shipment confirmation
- Test partial shipment
- Test reservation expiration (if implemented)

> **Why manual?** The core logic is where your engineering judgment shines. AI might suggest a basic CRUD, but you must design for correctness under concurrency, partial operations, and failure scenarios. Every line here should be yours.

---

## Phase 3: Shipment Processing & Mock Provider (Day 3 Afternoon - Day 4 Morning) [H]
**Goal:** Create Artisan command, queued job, and mock shipping provider.

### 3.1 Shipment Job [A]
- Generate job: `php artisan make:job ProcessShipment`
- **Manually write the handle() method** to:
  - Find pending shipment
  - Call InventoryService->confirmShipment() (or partial shipment logic)
  - Handle exceptions (retry or fail)
  - Mark shipment as failed on permanent error
- Make job idempotent: check if shipment already processed before acting.

### 3.2 Artisan Command [A]
- Generate command: `php artisan make:command ProcessShipments`
- **Manually write the handle() method** to:
  - Fetch pending shipments (limit 100)
  - Dispatch ProcessShipment job for each
  - Log results

### 3.3 Mock Shipping Provider [A]
- Create `app/Services/MockShippingProvider.php`
- **Manually design the interface** with methods:
  - `createShipment(Order $order): Shipment` (returns a shipment object with random outcome)
  - `trackShipment(string $trackingNumber): array` (simulates webhook callback)
- Implement random outcomes:
  - 70% success (returns tracking number, marks shipment as shipped after delay?)
  - 10% permanent failure (throws exception)
  - 10% timeout (simulates by sleeping long time? or just returns null?)
  - 10% duplicate confirmation (returns same tracking number twice)
- **Use this in tests and possibly in a development seeder to simulate webhooks.**

### 3.4 Queue Configuration [M]
- Configure queue workers (in `config/queue.php`)
- Set up retry attempts (e.g., 3 times) and backoff
- For failed jobs, log to `failed_jobs` table
- **Manually decide on retry strategy:** 
  - For transient failures (timeout), retry with exponential backoff.
  - For permanent failures (invalid address), do not retry.
  - How to distinguish? Mock provider can throw different exceptions.

### 3.5 Write Tests for Shipment Processing [M]
- Test job processes shipment successfully
- Test job handles permanent failure (does not retry after max attempts)
- Test job handles timeout (retries until success or max attempts)
- Test duplicate webhook detection (job is idempotent)
- Test worker failure mid-processing (transaction rollback)

> **Why hybrid?** AI can generate the job and command skeletons, but you must manually implement the business logic inside, decide on idempotency, error handling, and retry strategy.

---

## Phase 4: Testing Strategy & Execution (Day 4 Afternoon) [M]
**Goal:** Write comprehensive tests and ensure they pass.

### 4.1 Test Types [M]
- **Unit Tests:** InventoryService methods (with mocked repositories or using in-memory SQLite)
- **Feature Tests:** 
  - Test reservation API endpoints (if you build them) or test via Artisan/Tinker
  - Test shipment processing via queued jobs
  - Test concurrent reservations (using PHP processes or Laravel's `Http::pool`? or simulate with locks in tests)
- **Browser Tests (Optional):** Use Laravel Dusk to test UI if built, but focus on backend.

### 4.2 Key Test Scenarios [M] (Must Cover)
1. Two users reserve the last item simultaneously → only one succeeds, inventory correct.
2. Running reservation twice (same request duplicated) → idempotent? or second fails due to insufficient stock? (Decide: reservations should be idempotent? Probably not; duplicate reservation request should create two reservations? But business rule: same inventory must never be reserved twice. So we must prevent duplicate reservations for the same order? Or allow but check stock each time? 
   - We'll decide: each reservation request is for a specific order line. Duplicate request for same order and product should increase reservation? Or be rejected? 
   - Let's say: reservation is tied to an order line item. If the same order line is reserved twice, it's an error. We'll add unique constraint on (order_id, product_id) in reservations table? Or allow multiple reservations per order line? 
   - **Manually decide and justify.** For simplicity, we'll assume one reservation per order line item, so duplicate reservation attempt for same order/product will fail validation (or be ignored?).
3. Duplicate shipment webhook → inventory not deducted twice.
4. Worker retry after failure → inventory correct after eventual success.
5. Shipment timeout followed by confirmation → inventory deducted only once after confirmation.
6. Reservation cancellation → stock released.
7. Partial shipment → reservation updated correctly, inventory deducted only for shipped quantity.
8. Inventory transfer while reservations exist → decide: can transfer reserved stock? Probably not. Block transfer if reserved quantity > 0? Or allow transfer of available stock only? 
   - We'll decide: transfer only allowed on available stock (total - reserved). 
   - Implement transfer service that locks both inventories.
9. Concurrent requests updating inventory → test with multiple processes trying to reserve/release same stock.
10. SQL transaction rollback after failure → if exception thrown, inventory unchanged.

### 4.3 Run Tests and Fix Bugs [M]
- Use `php artisan test` or `vendor/bin/phpunit`
- Fix any failing tests
- Aim for high coverage on critical paths (service layer)

> **Why manual?** Testing strategy requires you to think about what can go wrong and how to verify correctness. AI can generate test skeletons, but you must design the test cases that probe your engineering decisions.

---

## Phase 5: Documentation (Day 5) [M]
**Goal:** Write README, ARCHITECTURE, and AI_USAGE documents.

### 5.1 README.md [M]
- Project title and description
- Setup instructions:
  - `git clone`
  - `cp .env.example .env`
  - `php artisan key:generate`
  - Configure database in `.env`
  - `php artisan migrate --seed`
  - `php artisan queue:work` (or use Horizon)
  - `npm install && npm run dev` (if using JS)
- How to run tests: `php artisan test`
- Assumptions (list your decisions from above)
- Known limitations

### 5.2 ARCHITECTURE.md [M]
- Domain model (with ERD diagram link or description)
- Reservation lifecycle (states: active, released, shipped, partially_fulfilled, expired)
- Inventory movement strategy (how movements are recorded and used)
- Concurrency handling (pessimistic/optimistic locking choice and why)
- Database design decisions (why chosen schema, indexes, constraints)
- Security considerations (validation, authorization, rate limiting on endpoints)
- Scaling strategy (read replicas for inventory reads? partitioning? caching?)
- Trade-offs (e.g., consistency vs. availability, complexity vs. performance)
- Future improvements (event sourcing, CQRS, saga pattern for distributed transactions)

### 5.3 AI_USAGE.md [M]
- How you used AI: 
  - For generating migration stubs, job/command skeletons, test skeletons.
  - For brainstorming edge cases (e.g., "what are failure scenarios in inventory systems?").
  - For researching Laravel queue best practices.
- Which parts were fully generated vs. manually designed:
  - Fully generated: migration files (after manual review), job/command classes (boilerplate only).
  - Manually designed: all business logic, schema decisions, test scenarios, documentation.
- Engineering decisions you personally made:
  - Concurrency locking strategy (pessimistic with lockForUpdate)
  - Inventory modeling (total and reserved columns)
  - Shipment confirmation logic (decrement total and reserved)
  - Handling of partial shipments (reduce reservation quantity)
  - Reservation expiration (not implemented, justified)
  - Mock shipping provider behavior
- What differentiates your solution:
  - Explicit inventory movement audit trail
  - Idempotent shipment processing
  - Clear separation of concerns (service layer, jobs, commands)
  - Comprehensive test coverage for failure scenarios
- Architectural trade-offs or improvements intentionally chosen:
  - Chose simplicity over event-sourcing for inventory (trade-off: harder to rebuild state, but simpler queries)
  - Decided against reservation expiration to avoid complexity (trade-off: reservations could linger if not released)
  - Used database transactions for atomicity (trade-off: limits horizontal scalability, but necessary for correctness)

### 5.4 Gather Evidence [M]
- Take screenshots of passing test suite (especially the concurrent reservation test)
- Record video walkthrough (see below)

> **Why manual?** Documentation must reflect your understanding and decisions. AI cannot justify your choices for you.

---

## Phase 6: Video Walkthrough (Day 6 Morning) [M]
**Goal:** Record a 15-20 minute video covering:
1. **Introduction (2-3 min):** 
   - Brief self-introduction
   - Mention any prior experience with ERP/inventory/logistics (if any)
   - Explain why you chose Laravel and this architecture
2. **Architecture Walkthrough (5 min):** 
   - Show ERD (from ARCHITECTURE.md)
   - Walk through reservation lifecycle
   - Explain inventory movement strategy
   - Show concurrency handling code snippet
   - Mention SOLID principles applied (e.g., Single Responsibility in services)
3. **Failure Scenario Demonstration (5-7 min):** 
   - Demo at least five scenarios using Tinker, tests, or a simple UI:
     a. Two users reserve last item simultaneously (show only one succeeds)
     b. Running reservation twice (show second fails or is handled)
     c. Duplicate shipment webhook (show inventory deducted once)
     d. Worker retry after failure (show job retries and succeeds)
     e. Shipment timeout followed by confirmation (show delay then success)
     f. Bonus: reservation cancellation, partial shipment, inventory transfer
   - Explain why inventory remains correct after each
4. **Testing Strategy (2-3 min):** 
   - Show test file snippets
   - Explain what you tested and why it matters for business risks
5. **AI Usage & Engineering Decisions (2-3 min):** 
   - Show AI_USAGE.md highlights
   - Discuss what you rejected from AI suggestions
   - Emphasize your ownership of core logic
6. **Future Improvements (1-2 min):** 
   - How to scale (read replicas, caching, sharding)
   - Remaining risks (network partitions, clock skew for expiration)
   - How to support millions of transactions (partitioning, async processing)

> **Why manual?** The video is where you demonstrate your communication skills and depth of understanding. AI cannot present your reasoning for you.

---

## Phase 7: Buffer & Polish (Day 6 Afternoon - Day 7) [M]
**Goal:** Use extra time to:
- Fix any issues found during video recording
- Polish documentation
- Ensure repository is clean (clear commit history, .gitignore, etc.)
- Prepare final submission (GitHub/GitLab repo link, video link)

---

## Summary of AI Usage Boundaries
| Task Area                     | AI Usage Level | Why                                                                 |
|-------------------------------|----------------|---------------------------------------------------------------------|
| Project Setup                 | Low            | Foundational decisions require manual execution.                    |
| Database Schema Design        | Hybrid         | AI can draft migrations, but you must decide columns/indexes.       |
| Core Business Logic           | None (Manual)  | This is the heart of your engineering judgment.                     |
| Shipment Processing Jobs      | Hybrid         | AI can scaffold, but you must implement logic and error handling.   |
| Mock Shipping Provider        | Hybrid         | AI can help with random logic, but you must define outcomes.        |
| Test Creation                 | Hybrid         | AI can generate test stubs, but you must design scenarios.          |
| Documentation                 | None (Manual)  | Must reflect your personal decisions and understanding.             |
| Video Walkthrough             | None (Manual)  | Demonstrates your communication and ownership.                      |

---

## Final Notes
- **Start with the database schema** – it informs everything else.
- **Write tests early** – especially for concurrency scenarios.
- **Iterate:** If a decision proves problematic (e.g., locking causes deadlocks), revisit and justify the change.
- **Commit often** with meaningful messages.
- **Use branches** for major features if helpful, but main branch should be deployable.
- **Submit:** 
  - Repository URL (public or private with access granted)
  - Video walkthrough URL (YouTube, Vimeo, or direct link)
  - Ensure README includes how to run the project and tests.

Good luck! Focus on correctness and clarity over feature completeness.