# Warehouse Inventory Reservation Engine

An enterprise-grade, concurrency-safe Inventory Reservation Engine built with **Laravel 12 (PHP 8.3)** and **MySQL**. Designed to eliminate overselling, prevent database deadlocks under concurrent write bursts, maintain a complete audit trail of quantity changes and state transitions, and process carrier shipments asynchronously with automated retries.

---

## 🌟 Key Features

- **Pessimistic Concurrency Locking:** Enforces `SELECT ... FOR UPDATE` (`lockForUpdate()`) to make overselling impossible.
- **Deadlock Prevention Algorithm:** Multi-row lock operations (shipment confirmations & warehouse transfers) sort inventory IDs in ascending numeric order to prevent database deadlocks.
- **Service Layer Architecture:** Action classes implementing Single Responsibility Principle (SRP), orchestrated by `InventoryService` bound via `InventoryServiceInterface` (DIP).
- **Dual Audit Trail:** 
  - `inventory_movements`: Tracks every physical inventory quantity shift (`reserve`, `release`, `ship`, `transfer_in`, `transfer_out`, `expire`).
  - `reservation_history`: Tracks reservation status transitions (`active`, `released`, `fulfilled`, `expired`).
- **Resilient Async Shipment Queue Pipeline:** Queued job (`ProcessShipment`) handling double-idempotency, exponential backoff retries for transient carrier timeouts, and immediate failure handling for unrecoverable address errors.
- **Mock Shipping Carrier:** Simulated carrier implementation returning randomized outcomes (70% success, 10% timeout, 10% invalid address, 10% duplicate tracking) for testing network resilience.
- **Automated Expiration Cleanup:** Console command (`php artisan inventory:expire-reservations`) to safely sweep and free timed-out reservations.
- **100% Test Coverage:** 48 comprehensive feature and unit test cases running against MySQL in ~2.5 seconds.

---

## 🏗 System Architecture

```
                                 ┌───────────────────────────────┐
                                 │     InventoryServiceInterface │
                                 └───────────────┬───────────────┘
                                                 │ (Bound in AppServiceProvider)
                                 ┌───────────────▼───────────────┐
                                 │       InventoryService        │
                                 └───────────────┬───────────────┘
                                                 │ (Delegates)
        ┌───────────────────┬────────────────────┼────────────────────┬───────────────────┐
        │                   │                    │                    │                   │
  ┌─────▼───────┐     ┌─────▼───────┐     ┌──────▼──────┐      ┌──────▼──────┐     ┌──────▼──────┐
  │  Reserve    │     │   Release   │     │   Confirm   │      │   Partial   │     │  Transfer   │
  │ Inventory   │     │ Reservation │     │  Shipment   │      │  Shipment   │     │ Inventory   │
  │   Action    │     │   Action    │     │   Action    │      │   Action    │     │   Action    │
  └─────────────┘     └─────────────┘     └─────────────┘      └─────────────┘     └─────────────┘
```

For detailed architectural justifications and design decisions, see:
- [ARCHITECTURE.md](ARCHITECTURE.md) — Comprehensive technical design document.
- [PHASE3_SHIPMENT_PROCESSING.md](PHASE3_SHIPMENT_PROCESSING.md) — Async shipment queue & mock carrier integration documentation.
- [TESTING.md](TESTING.md) — Detailed breakdown of test cases and execution setup.
- [AI_USAGE.md](AI_USAGE.md) — AI pair-programming usage log and manual decision matrix.

---

## 🚀 Getting Started

### Prerequisites

- **PHP:** >= 8.2
- **MySQL:** >= 8.0
- **Composer:** >= 2.0

### Setup Instructions

1. **Clone the repository:**
   ```bash
   git clone <repository-url>
   cd warehouse-inventory
   ```

2. **Install PHP dependencies:**
   ```bash
   composer install
   ```

3. **Environment Configuration:**
   Copy `.env.example` to `.env` and configure your MySQL database credentials:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=warehouse_inventory
   DB_USERNAME=root
   DB_PASSWORD=your_password
   ```

4. **Generate Application Key:**
   ```bash
   php artisan key:generate
   ```

5. **Run Database Migrations & Seeders:**
   ```bash
   php artisan migrate --seed
   ```

6. **Start Queue Worker:**
   ```bash
   php artisan queue:work --tries=3
   ```

---

## 🛠 Usage & Console Commands

### Process Pending Shipments
Dispatches queued `ProcessShipment` jobs for all pending shipments in batches:
```bash
php artisan inventory:process-shipments --limit=100
```

### Sweeping Expired Reservations
Finds active reservations past their `expires_at` timestamp, releases their reserved stock back into the available pool, and logs audit movements:
```bash
php artisan inventory:expire-reservations
```

---

## 🧪 Running Tests

The test suite runs against your MySQL database using Pest 3.

```bash
# Run all feature tests
php artisan test

# Run specific test suites
php artisan test tests/Feature/ReserveAndReleaseTest.php
php artisan test tests/Feature/ConfirmShipmentTest.php
php artisan test tests/Feature/PartialShipmentAndTransferTest.php
php artisan test tests/Feature/ReservationExpirationTest.php
php artisan test tests/Feature/ConcurrentReservationTest.php
php artisan test tests/Feature/ProcessShipmentTest.php
```

### Test Suite Summary

```text
PASS  Tests\Feature\ReserveAndReleaseTest (12 tests)
PASS  Tests\Feature\ConfirmShipmentTest (7 tests)
PASS  Tests\Feature\PartialShipmentAndTransferTest (11 tests)
PASS  Tests\Feature\ReservationExpirationTest (7 tests)
PASS  Tests\Feature\ConcurrentReservationTest (4 tests)
PASS  Tests\Feature\ProcessShipmentTest (7 tests)

Tests:    48 passed (117 assertions)
Duration: 2.58s
```

---

## 📌 Project Assumptions & Limitations

1. **Available Stock Formula:** Stock availability is strictly defined as `available_quantity = total_quantity - reserved_quantity`. Stock cannot be reserved if `available_quantity < requested_quantity`.
2. **Pessimistic Row Locks:** Requires a transactional database engine (MySQL InnoDB) that supports `SELECT ... FOR UPDATE`. SQLite in-memory databases do not support pessimistic row locking.
3. **Queue Driver:** Uses the `database` queue driver for simplicity and local execution without requiring Redis.

---

## 📄 License

This project is open-source software licensed under the [MIT license](LICENSE).
