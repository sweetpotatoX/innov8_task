# Multi-Warehouse Inventory & Fulfillment Tracking System

A high-concurrency, resilient **Warehouse Inventory & Automated Fulfillment Engine** built with **Laravel 11**, **React (Vite)**, **MySQL**, **Redis**, and **Nginx**.

Designed to maintain strict inventory consistency under concurrent requests, handle partial shipments, auto-expire unfulfilled reservations, safely process duplicate 3rd-party webhooks, and scale horizontally using Docker Compose.

---

## 📋 Table of Contents
1. [Key Architecture & Features](#key-architecture--features)
2. [Database & Seeders Architecture](#database--seeders-architecture)
3. [Setup Instructions (Local Development)](#setup-instructions-local-development)
4. [Docker Setup & Container Execution](#docker-setup--container-execution)
5. [How to Run Tests](#how-to-run-tests)
6. [Assumptions](#assumptions)
7. [Known Limitations](#known-limitations)

---

## ⚡ Key Architecture & Features

- **Pessimistic Concurrency Locking**: Uses `DB::transaction()` combined with `lockForUpdate()` during inventory reservations and transfers to prevent race conditions and overselling.
- **Dual-Key Webhook Idempotency**: `WebhookController` validates both `shipment_id` and `tracking_number` to safely digest duplicate 3rd-party delivery callbacks without double-deducting stock or crashing.
- **Asynchronous Shipment Queue**: Fulfillments are dispatched to a Redis queue processed by background workers (`php artisan queue:work`) with automatic retry policies (`tries = 3`, backoff).
- **Redis Caching Layer**: Dashboard metrics and product inventories are cached in Redis (`TTL = 3s`) to protect the database from automated frontend polling.
- **Nginx Load Balancer**: Docker setup features an Nginx reverse proxy distributing HTTP traffic across **3 load-balanced PHP application container replicas**.
- **Reservation Expiration Sweeper**: Scheduled Artisan command (`inventory:expire-reservations`) automatically releases stock locked by expired reservations (default 60 minutes).
- **Partial Fulfillment & Inventory Transfer**: Supports splitting reservations for partial shipping and moving available stock between warehouses.

---

## 🗄️ Database & Seeders Architecture

### Database Schema
- **`products`**: Catalog items (`sku`, `name`, `price`).
- **`warehouses`**: Physical fulfillment locations (`name`, `location`).
- **`inventories`**: Pivot mapping stock per warehouse (`product_id`, `warehouse_id`, `total_quantity`, `reserved_quantity`). Available stock is calculated dynamically: `total_quantity - reserved_quantity`.
- **`orders`**: Customer orders awaiting fulfillment (`order_number`, `status`, `total_amount`).
- **`reservations`**: Active stock holds (`product_id`, `warehouse_id`, `order_id`, `quantity`, `status`, `expires_at`).
- **`shipments`**: Dispatched shipments (`order_id`, `warehouse_id`, `tracking_number`, `status`, `shipped_at`).

### How Seeders Work
Executing `php artisan db:seed` runs `DatabaseSeeder`, which orchestrates:
1. **`WarehouseSeeder`**: Seeds 3 regional fulfillment centers (Main Warehouse, East Coast Hub, West Coast Depot).
2. **`ProductSeeder`**: Seeds sample tech hardware (Laptops, Smartphones, Headphones).
3. **`InventorySeeder`**: Distributes stock quantities across all 3 warehouses.
4. **`ReservationSeeder`**: Generates initial active reservations for testing.

---

## 💻 Setup Instructions (Local Development)

### Prerequisites
- **PHP**: 8.2 or higher
- **Composer**: 2.x+
- **Node.js**: 18+ and npm
- **Database**: SQLite (default local) or MySQL

### Installation Steps

1. **Clone the repository and enter directory**:
   ```bash
   cd warehouse-inventory
   ```

2. **Install PHP and Node dependencies**:
   ```bash
   composer install
   npm install
   ```

3. **Configure Environment File**:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Run Database Migrations & Seeders**:
   ```bash
   php artisan migrate:fresh --seed
   ```

5. **Build Frontend Assets**:
   ```bash
   npm run build
   ```

6. **Start Local Application Servers**:
   In separate terminal windows, run:
   ```bash
   # Terminal 1: Web Server
   php artisan serve

   # Terminal 2: Queue Worker
   php artisan queue:work

   # Terminal 3 (Optional): Asset Watcher
   npm run dev
   ```
   Open `http://localhost:8000` in your web browser.

---

## 🐳 Docker Setup & Container Execution

The application is containerized with a 5-service Docker Compose architecture:

- **`web`**: Nginx Web Server / Load Balancer (Port `8000`).
- **`app`**: 3 Load-Balanced PHP-FPM 8.2 replicas.
- **`worker`**: Dedicated PHP Queue Worker (`php artisan queue:work redis`).
- **`db`**: MySQL 8.0 Database (Port `3306`).
- **`redis`**: Redis Cache & Queue Broker (Port `6379`).

### Step-by-Step Docker Deployment

1. **Ensure Docker Desktop is running on your computer**.

2. **Create `.env` file configured for Docker**:
   ```bash
   cp .env.example .env
   ```

3. **Build and launch the Docker stack**:
   ```bash
   docker compose up -d --build
   ```

4. **Install Dependencies & Initialize Database**:
   Since the codebase mounts your local workspace, and dependency folders (`vendor/` and `node_modules/`) are not tracked by Git, they must be installed and built:
   ```bash
   # 1. Install PHP dependencies inside the app container
   docker compose exec app composer install

   # 2. Install & Build frontend assets inside the app container
   docker compose exec app npm install
   docker compose exec app npm run build

   # 3. Generate application key inside the container
   docker compose exec app php artisan key:generate

   # 4. Run migrations and seed the database inside the container
   docker compose exec app php artisan migrate:fresh --seed
   ```

5. **Access Application**:
   Navigate to `http://localhost:8000`.

---

## 🧪 How to Run Tests

The repository includes comprehensive feature tests verifying database locking, partial shipping, queue processing, and duplicate webhook idempotency.

### Automated Tests
Run the Pest test suite locally:
```bash
php artisan test
```

Or run the tests inside the Docker container environment:
```bash
docker compose exec app php artisan test
```

### Manual Edge Case Testing Guide

- **Test Reservation Expiration (10-Second Quick Test)**:
  1. Temporarily change `'expires_at'` in `app/Actions/ReserveInventoryAction.php` to `now()->addSeconds(10)`.
  2. Click **Reserve** on the frontend dashboard.
  3. Wait 10 seconds, then run:
     ```bash
     php artisan inventory:expire-reservations
     ```
  4. Notice the reservation expires and stock returns to the available pool.

- **Test Duplicate Delivery Webhooks**:
  Simulate sending the exact same webhook payload twice to `POST /api/webhooks/shipping/delivery`:
  ```json
  {
    "shipment_id": 1,
    "tracking_number": "TRK-1001",
    "status": "delivered"
  }
  ```
 - **Reactive Event-Driven Expiration**: Dispatches a delayed Redis queue job (`ExpireReservationJob`) at the exact `expires_at` timestamp for sub-second reactive stock release upon expiration.
- **Docker Scheduler Container**: Features a dedicated `innov8_scheduler` container running `php artisan schedule:work` 24/7 as a zero-maintenance safety net.
- **Smart Stock Transfer & Reservation Re-assignment**: Supports transferring total inventory stock between warehouses while automatically updating and re-assigning active `Reservation` records to the destination warehouse.

- **Async Chunked Expiration Sweeper**: Upgraded `ExpireReservationsCommand` to process records via memory-safe `chunkById(500)` batches and dispatch asynchronous `ExpireReservationJob` queue tasks across Redis workers.

---

## 📌 Assumptions

1. **Order State Prior to Reservation**: Orders exist with a `paid` or `pending` status prior to reservation initiation.
2. **Mock Shipping Provider**: External 3rd-party logistics APIs are simulated via `MockShippingProvider` with configurable success/delay parameters.
3. **Reservation Expiration Window**: Unfulfilled inventory reservations expire after 60 minutes unless manually renewed or shipped.
4. **Webhook Identifier Payload**: 3rd-party delivery webhooks provide both `shipment_id` and `tracking_number`.

---

## ⚠️ Known Limitations & Enterprise Scaling Roadmap

1. **Audit Table Growth & Bloat**: The `inventory_movements` and `reservation_history` tables record every single transaction, reservation, release, transfer, and shipment. In a high-throughput enterprise environment processing millions of daily orders, these tables will grow into hundreds of millions of rows, impacting query performance.
   - *Enterprise Fix:* Implement MySQL Table Partitioning (e.g. partitioning `inventory_movements` by month) or asynchronously stream audit logs out to an analytical Data Warehouse (e.g., Snowflake, BigQuery) or a NoSQL log store (Elasticsearch, DynamoDB).
2. **No Soft Deletes on Master Data**: Master data entities (`Product`, `Warehouse`, `Inventory`) do not use soft deletes and rely on `$table->foreignId(...)->constrained()->cascadeOnDelete()`. In real ERP / WMS systems, deleting a product or warehouse hard-deletes associated history or fails foreign key constraints.
   - *Enterprise Fix:* Implement Laravel's `SoftDeletes` trait on `Product` and `Warehouse` models so master data can be safely archived without deleting historical transaction ledgers.
3. **No Multi-Warehouse Order Splitting (Omnichannel Sourcing)**: `ReserveInventoryAction` validates reservations against a single specified warehouse. If Warehouse A has 3 units and Warehouse B has 2 units, a reservation request for 5 units fails, even though 5 total units exist across the network.
   - *Enterprise Fix:* Implement an Order Allocation Engine (Omnichannel Sourcing Algorithm) that automatically splits multi-item reservations across multiple fulfillment centers.
4. **Lack of Transaction Deadlock Retries**: Critical actions use `DB::transaction()`. Under extreme concurrent traffic, MySQL InnoDB can occasionally hit a deadlock (`SQLSTATE[40001]`). Currently, `DB::transaction()` is called without retry attempt parameters, so a deadlocked request throws an exception immediately instead of retrying.
   - *Enterprise Fix:* Pass retry attempts to `DB::transaction(fn () => ..., 5)` to automatically retry deadlocked database operations with exponential backoff.
5. **Frontend HTTP Polling vs. Real-Time WebSockets**: The React dashboard uses periodic HTTP polling (`setInterval` every 5 seconds) to refresh metrics. Under high user concurrency, polling creates unnecessary HTTP request traffic.
   - *Enterprise Fix:* Replace HTTP polling with a WebSocket / Event Broadcasting architecture (using Laravel Reverb, Pusher, or Soketi) to stream live stock updates only when inventory changes.
6. **Single Database Instance (No Read Replicas)**: All database read queries and write operations hit the same primary MySQL container (`innov8_db`).
   - *Enterprise Fix:* Configure read/write connection splitting in `config/database.php` (`DB_HOST_READ` vs `DB_HOST_WRITE`) to route read traffic to scaled MySQL Read-Replicas.
7. **No Circuit Breaker for 3rd-Party Shipping APIs**: If an external shipping carrier's API experiences a complete outage, the worker queue will continue retrying and pounding the broken endpoint until retries deplete.
   - *Enterprise Fix:* Implement a Circuit Breaker pattern (using Redis to track consecutive API failures) to temporarily pause job dispatching when a 3rd-party logistics service goes down.
8. **No `Idempotency-Key` Header for Reservation Creation**: If a mobile app or frontend client sends `POST /api/reservations` and experiences a network disconnect before receiving the response, retrying the network request could create a duplicate reservation.
   - *Enterprise Fix:* Implement an `Idempotency-Key` middleware that caches response hashes in Redis for 24 hours to prevent duplicate mutating HTTP requests.
9. **No Dynamic Multi-Tenant Rate Limiting**: The current rate limiters enforce static limits (60 req/min for API, 30 req/min for webhooks) regardless of user role or SLA tier.
   - *Enterprise Fix:* Implement dynamic rate limiters based on User Tiers (e.g., Enterprise API keys: 10,000 req/min; Standard Users: 60 req/min).
10. **Lack of Automated Database Disaster Recovery & PITR**: MySQL runs inside a local Docker volume without automated Point-In-Time Recovery (PITR) or automated backups to cloud storage.
    - *Enterprise Fix:* Configure MySQL binary logging (binlogs) and automated daily volume snapshots streamed to AWS S3.
11. **No Centralized APM & Queue Lag Monitoring**: Application logs are written to text files within containers rather than ingested into a centralized observability stack.
    - *Enterprise Fix:* Integrate OpenTelemetry / Sentry for exception tracking and Prometheus + Grafana metrics for monitoring queue lag and DB query latencies.
