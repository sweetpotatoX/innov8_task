# Inventory Engine — Testing Documentation

This document provides a comprehensive report of the testing strategy, test cases, environment setup, and verification process implemented for the Core Inventory Reservation Engine.

---

## 1. Overview & Testing Strategy

The testing suite validates the business logic, state machines, audit trails, and concurrency protections of the Inventory Engine. 

### Key Principles Applied
1. **Real Database Testing:** Tests run against MySQL rather than SQLite to validate MySQL-specific features like `SELECT ... FOR UPDATE` (`lockForUpdate()`) and foreign key constraint behavior.
2. **Database Isolation:** Every test uses Pest's `RefreshDatabase` trait (`Illuminate\Foundation\Testing\RefreshDatabase`), ensuring that each test starts with a clean schema state and runs in isolation without lingering data.
3. **Data Factories & Helper Generators:** Factories for `Product`, `Warehouse`, `Inventory`, `Order`, `Reservation`, and `Shipment` are used alongside inline helper functions (`makeInventory()`, `makeShipmentScenario()`, `makeActiveReservation()`, `makeExpiredReservation()`) to keep test setup concise and readable.
4. **Exception Path Coverage:** Tests explicitly verify both "happy path" state changes and failure modes (e.g., throwing `InsufficientInventoryException`, `InvalidReservationException`, `InvalidShipmentException`, `InventoryNotFoundException`).
5. **Side-Effect Assertions:** Beyond return values, tests assert database side effects: `reserved_quantity` adjustments, `total_quantity` changes, `InventoryMovement` entries, and `ReservationHistory` audit logs.

---

## 2. Test Execution Summary

- **Framework:** Pest 3 (PHPUnit underlying)
- **Database Engine:** MySQL 8
- **Total Test Suites:** 5 files
- **Total Test Cases:** 41 tests
- **Total Assertions:** 91 assertions
- **Pass Rate:** 100% (0 failures, 0 warnings)
- **Execution Time:** ~2.58 seconds

```bash
# Execution Command
php artisan test tests/Feature/ReserveAndReleaseTest.php \
                 tests/Feature/ConfirmShipmentTest.php \
                 tests/Feature/PartialShipmentAndTransferTest.php \
                 tests/Feature/ReservationExpirationTest.php \
                 tests/Feature/ConcurrentReservationTest.php
```

---

## 3. Detailed Test Cases Breakdown

### 3.1 Reservation & Release (`tests/Feature/ReserveAndReleaseTest.php`)

Tests the core reservation lifecycle (`ReserveInventoryAction` and `ReleaseReservationAction`).

| # | Test Case Title | Scenario & Execution Flow | Assertions & Expected Outcome |
|---|----------------|---------------------------|-------------------------------|
| 1 | `creates a reservation when sufficient stock is available` | Setup inventory (`total=100`, `reserved=0`). Call `ReserveInventoryAction::execute(qty: 30)`. | Returns active `Reservation` instance, `quantity=30`, `expires_at` populated. `inventory.reserved_quantity` becomes 30. |
| 2 | `logs an inventory movement of type reserve` | Execute reservation of quantity 20. Query `inventory_movements` table. | Finds movement record with `movement_type='reserve'`, `quantity=20`, linked to the reservation. |
| 3 | `sets expires_at to approximately one hour from now` | Execute reservation of quantity 5. Inspect `expires_at` timestamp. | `expires_at` is in the future and within 60-61 minutes of `now()`. |
| 4 | `throws InsufficientInventoryException when available stock is too low` | Setup inventory (`total=50`, `reserved=40` → available 10). Request reservation of quantity 20. | Throws `InsufficientInventoryException::class`. |
| 5 | `does not modify the inventory when reservation fails due to insufficient stock` | Setup inventory (`total=50`, `reserved=45`). Attempt reservation of 10 inside `try/catch`. | Catch exception, refresh inventory: `reserved_quantity` remains 45. `Reservation::count()` remains 0. |
| 6 | `throws InsufficientInventoryException when requesting exactly 0 available` | Setup inventory (`total=30`, `reserved=30` → available 0). Request reservation of quantity 1. | Throws `InsufficientInventoryException::class`. |
| 7 | `throws InventoryNotFoundException for unknown product+warehouse combination` | Call `ReserveInventoryAction` with invalid IDs (`productId: 99999`, `warehouseId: 99999`). | Throws `InventoryNotFoundException::class`. |
| 8 | `releases an active reservation and frees reserved stock` | Create active reservation (`quantity=30`). Execute `ReleaseReservationAction::execute()`. | `reservation.status` updates to `released`. `inventory.reserved_quantity` decrements from 30 to 0. |
| 9 | `logs an inventory movement of type release` | Execute release on active reservation (`quantity=25`). Query `inventory_movements`. | Finds movement record with `movement_type='release'`, `quantity=25`. |
| 10 | `creates a reservation history record on release` | Execute release on active reservation (`quantity=10`). Query `reservation_history`. | Finds history record with `old_status='active'` and `new_status='released'`. |
| 11 | `throws InvalidReservationException when releasing a non-active reservation` | Setup reservation with `status='released'`. Attempt to release again. | Throws `InvalidReservationException::class`. |
| 12 | `does not decrement inventory when releasing a non-active reservation` | Setup reservation with `status='fulfilled'` (`reserved=20`). Attempt release inside `try/catch`. | Catch exception: `inventory.reserved_quantity` remains 20. |

---

### 3.2 Confirm Shipment (`tests/Feature/ConfirmShipmentTest.php`)

Tests full order shipment confirmation (`ConfirmShipmentAction`).

| # | Test Case Title | Scenario & Execution Flow | Assertions & Expected Outcome |
|---|----------------|---------------------------|-------------------------------|
| 13 | `marks shipment as shipped and fulfills all active reservations` | Setup order with pending shipment and active reservation (`qty=40`). Execute `ConfirmShipmentAction`. | `shipment.status` becomes `shipped`, `shipped_at` is set, `reservation.status` becomes `fulfilled`. `total_quantity` drops from 100 to 60, `reserved_quantity` drops from 40 to 0. |
| 14 | `decrements total_quantity and reserved_quantity by the reservation quantity on shipment` | Setup inventory (`total=200`, `reserved=50`). Execute shipment confirmation. | `total_quantity` becomes 150, `reserved_quantity` becomes 0. |
| 15 | `logs an inventory movement of type ship for each fulfilled reservation` | Confirm shipment for active reservation (`qty=20`). Query `inventory_movements`. | Finds movement record with `movement_type='ship'` and `quantity=20`. |
| 16 | `creates a reservation history record when reservation is fulfilled` | Confirm shipment for reservation. Query `reservation_history`. | History record created with `old_status='active'`, `new_status='fulfilled'`. |
| 17 | `throws InvalidShipmentException when confirming a non-pending shipment` | Setup shipment with `status='shipped'`. Attempt to confirm shipment. | Throws `InvalidShipmentException::class`. |
| 18 | `does not change inventory when confirming an already-shipped shipment` | Attempt to confirm already-shipped shipment inside `try/catch`. | `inventory.total_quantity` and `reserved_quantity` remain unchanged. |
| 19 | `handles a shipment with no active reservations gracefully` | Confirm pending shipment on order with 0 reservations. | `shipment.status` updates to `shipped` without throwing errors. |

---

### 3.3 Partial Shipment & Warehouse Transfer (`tests/Feature/PartialShipmentAndTransferTest.php`)

Tests partial stock shipments (`PartialShipmentAction`) and cross-warehouse transfers (`TransferInventoryAction`).

| # | Test Case Title | Scenario & Execution Flow | Assertions & Expected Outcome |
|---|----------------|---------------------------|-------------------------------|
| 20 | `reduces inventory and reservation quantity when partially shipping` | Setup reservation (`qty=50`, `reserved=50`, `total=100`). Execute `PartialShipmentAction::execute(qty: 20)`. | `total_quantity` becomes 80, `reserved_quantity` becomes 30, `reservation.quantity` becomes 30, `status` remains `active`. |
| 21 | `marks reservation as fulfilled when entire remaining quantity is shipped partially` | Execute partial shipment for full quantity (`50` out of `50`). | `reservation.status` updates to `fulfilled`, `reservation.quantity` becomes 0. |
| 22 | `creates a reservation history record when partial shipment fulfills a reservation` | Execute partial shipment fulfilling reservation. Query `reservation_history`. | History record created (`old_status='active'`, `new_status='fulfilled'`). |
| 23 | `logs a ship movement for the partially shipped quantity` | Execute partial shipment of quantity 15. Query `inventory_movements`. | Finds movement record with `movement_type='ship'` and `quantity=15`. |
| 24 | `throws InvalidReservationException when partially shipping a non-active reservation` | Attempt partial shipment on reservation with `status='released'`. | Throws `InvalidReservationException::class`. |
| 25 | `throws InsufficientInventoryException when quantityToShip exceeds reservation quantity` | Setup reservation (`qty=10`). Attempt partial shipment of `99`. | Throws `InsufficientInventoryException::class`. |
| 26 | `does not modify inventory when partial shipment fails` | Attempt invalid partial shipment inside `try/catch`. | Inventory `total_quantity` (100) and `reserved_quantity` (10) remain unchanged. |
| 27 | `moves available stock from source to destination warehouse` | Setup Source (`total=100`) and Dest (`total=0`). Transfer 50 items. | `source.total_quantity` becomes 50. `dest.total_quantity` becomes 50. |
| 28 | `logs transfer_out and transfer_in movements` | Transfer 30 items between warehouses. Query `inventory_movements`. | Source gets `transfer_out` movement (30). Dest gets `transfer_in` movement (30). |
| 29 | `throws InsufficientInventoryException when transferring more than available stock` | Source has `total=100`, `reserved=90` (available 10). Request transfer of 50. | Throws `InsufficientInventoryException::class`. |
| 30 | `creates destination inventory if it does not exist on transfer` | Source has stock. Destination warehouse has NO `inventory` row. Transfer 20. | Automatically creates destination `inventory` row with `total_quantity=20`. |

---

### 3.4 Reservation Expiration (`tests/Feature/ReservationExpirationTest.php`)

Tests automated reservation expiration (`ExpireReservationAction` and Artisan `inventory:expire-reservations` command).

| # | Test Case Title | Scenario & Execution Flow | Assertions & Expected Outcome |
|---|----------------|---------------------------|-------------------------------|
| 31 | `expires an active reservation and frees reserved stock` | Setup expired reservation (`expires_at = 5 mins ago`). Call `ExpireReservationAction::execute()`. | `reservation.status` becomes `expired`. `inventory.reserved_quantity` decrements to 0. |
| 32 | `logs an inventory movement of type expire` | Expire reservation. Query `inventory_movements`. | Finds movement record with `movement_type='expire'`. |
| 33 | `creates a reservation history entry on expiration` | Expire reservation. Query `reservation_history`. | History record created (`old_status='active'`, `new_status='expired'`). |
| 34 | `throws InvalidReservationException when expiring a non-active reservation` | Attempt to expire reservation with `status='released'`. | Throws `InvalidReservationException::class`. |
| 35 | `artisan command expires only reservations past their expires_at` | Create Reservation A (`expires_at = 30 mins ago`) and Reservation B (`expires_at = 1 hr in future`). Run `php artisan inventory:expire-reservations`. | Reservation A becomes `expired` (`reserved=0`). Reservation B remains `active` (`reserved=20`). |
| 36 | `artisan command outputs a success message` | Run Artisan command with an expired reservation present. | Console output contains `"Successfully expired"`. Command exits 0. |
| 37 | `artisan command outputs message when no reservations to expire` | Run Artisan command with 0 expired reservations. | Console output contains `"No expired reservations found."`. Command exits 0. |

---

### 3.5 Concurrency Simulation (`tests/Feature/ConcurrentReservationTest.php`)

Tests race-condition state machine behavior, locking logic, and transaction rollbacks.

| # | Test Case Title | Scenario & Execution Flow | Assertions & Expected Outcome |
|---|----------------|---------------------------|-------------------------------|
| 38 | `prevents the second reservation from succeeding when stock is exhausted` | Stock `total=10`. Order 1 reserves 10 (succeeds). Order 2 attempts to reserve 1 more. | Order 2 call throws `InsufficientInventoryException::class`. Stock is not oversold. |
| 39 | `rolls back the transaction on failure — no reservation record created` | Inventory `available=0`. Attempt reservation of 1 item inside `try/catch`. | Exception caught. `Reservation::count()` is 0 (database transaction rolled back cleanly). |
| 40 | `two sequential requests for half the stock both succeed` | Stock `total=100`. Order 1 reserves 50. Order 2 reserves 50. | Both reservations active. `inventory.reserved_quantity` becomes 100. `available` becomes 0. |
| 41 | `third request fails after two sequential requests exhaust available stock` | Stock `total=100`. Order 1 reserves 60. Order 2 reserves 40. Order 3 requests 1 item. | Order 3 call throws `InsufficientInventoryException::class`. |

---

## 4. How the Testing Was Environmentally Configured

1. **PHPUnit Configuration (`phpunit.xml`):**
   ```xml
   <php>
       <env name="APP_ENV" value="testing"/>
       <env name="DB_CONNECTION" value="mysql"/>
       <env name="DB_DATABASE" value="warehouse_inventory"/>
   </php>
   ```
2. **Pest Configuration (`tests/Pest.php`):**
   ```php
   pest()->extend(TestCase::class)
       ->use(RefreshDatabase::class)
       ->in('Feature');
   ```
3. **Database Concurrency & Deadlock Prevention in Action Classes:**
   - Single-row operations (`Reserve`, `Release`, `PartialShipment`, `Expire`) wrap queries in `DB::transaction()` and execute `lockForUpdate()` on the `Inventory` model row before reading `availableQuantity`.
   - Multi-row operations (`ConfirmShipment`, `TransferInventory`) collect all target inventory IDs, sort them in ascending numeric order, and execute a bulk `whereIn('id', $ids)->orderBy('id')->lockForUpdate()` query to eliminate deadlock possibilities.

---

## 5. Verification Commands

To re-verify all 41 test cases at any time, run:

```bash
php artisan test tests/Feature/ReserveAndReleaseTest.php tests/Feature/ConfirmShipmentTest.php tests/Feature/PartialShipmentAndTransferTest.php tests/Feature/ReservationExpirationTest.php tests/Feature/ConcurrentReservationTest.php
```
