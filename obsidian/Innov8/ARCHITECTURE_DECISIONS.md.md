# [[Project Plan for Inventory Reservation Engine_v2]] 
## Phase 0: Foundation & Architectural Decisions

This document outlines the initial setup of the Warehouse Inventory Reservation Engine, detailing the technical choices made, the alternatives considered, and the rationale behind rejecting those alternatives to ensure the system strictly adheres to the project constraints.

## 1. Project Initialization & Frontend Stack

**Action:** Initialized a blank Laravel project without starter kits, explicitly choosing standard Blade templates.
**Why:** The primary evaluation criteria heavily weight backend concurrency, database transactional integrity, and inventory correctness. Setting up a lightweight, server-rendered application ensures maximum development time is spent on the core engine.
**Alternatives Considered:** React, Vue, Svelte, or Laravel Breeze (which uses Tailwind CSS).
**Why Rejected:** The project constraints explicitly requested Bootstrap and jQuery. Using modern SPA frameworks or Tailwind-based starter kits violates these constraints, introduces unnecessary Vite build pipeline complexities, and distracts from the core architectural challenges of the inventory engine.

## 2. Authentication Scaffolding

**Action:** Installed the legacy `laravel/ui` package to generate Bootstrap and jQuery authentication scaffolding (`php artisan ui bootstrap --auth`).
**Why:** It provides instant, out-of-the-box user authentication matching the exact technology stack requested by the evaluators.
**Alternatives Considered:** Laravel Breeze, Jetstream, or Fortify.
**Why Rejected:** Breeze and Jetstream rely heavily on Tailwind CSS, Inertia.js, or Livewire. Manually rewiring these modern packages to use Bootstrap and jQuery is an inefficient use of time given the strict 4-day project deadline.

## 3. Database Engine: MariaDB via XAMPP

**Action:** Configured the application to use MariaDB (via XAMPP) utilizing the standard `mysql` database driver.
**Why:** MariaDB is a drop-in replacement for MySQL. Crucially, it utilizes the InnoDB storage engine, which perfectly supports the ACID transactions and row-level pessimistic locking (`SELECT ... FOR UPDATE`) required to prevent race conditions during concurrent inventory reservations.
**Alternatives Considered:** PostgreSQL or containerized MySQL via Laravel Sail (Docker).
**Why Rejected:** Docker is listed only as an optional requirement. XAMPP provides an immediate, frictionless local development environment. PostgreSQL, while powerful, is unnecessary since MariaDB fully supports the locking mechanisms needed to score highly on the concurrency evaluation.

## 4. API & Webhook Foundation

**Action:** Installed Laravel Sanctum (`php artisan install:api`).
**Why:** To establish a secure foundation for the mock shipping provider. The system requires simulating incoming shipment webhook callbacks. Sanctum allows for clean, token-authenticated API routes to handle these incoming, potentially duplicate, shipment confirmations safely.
**Alternatives Considered:** Laravel Passport or standard session-based CSRF routes.
**Why Rejected:** Passport requires an entire OAuth2 server, which is massive overkill for a mock webhook endpoint. CSRF is designed for browser sessions, not incoming server-to-server webhooks. Sanctum is lightweight and native.

## 5. Queue System Configuration

**Action:** Set `QUEUE_CONNECTION=database` in the `.env` file and prepared the database queue tables.
**Why:** The application must handle asynchronous background jobs, permanent failures, retry mechanics, and idempotency (duplicate job prevention). A database-driven queue allows for seamless local testing of worker crashes and transaction rollbacks without configuring external services.
**Alternatives Considered:** Redis or RabbitMQ.
**Why Rejected:** While Redis is industry-standard for production queues, introducing an in-memory datastore adds an unnecessary layer of local configuration for this specific technical assessment. The database driver is sufficient to demonstrate fault-tolerant queued job architecture.

## 6. Development & Profiling Tooling

**Action:** Installed `fruitcake/laravel-debugbar` and `barryvdh/laravel-ide-helper` as development dependencies.
**Why:** 
*   **Debugbar:** Allows real-time visualization of database queries during manual testing. This is critical for proving that the N+1 query problem is avoided and visually confirming that the database transaction locks are executing correctly.
*   **IDE Helper:** Provides strong autocompletion for Laravel facades, speeding up development and reducing syntax errors.
**Alternatives Considered:** Laravel Telescope or relying solely on log files.
**Why Rejected:** Telescope is a heavy, database-driven logging tool that requires its own migrations and dashboard. Debugbar provides instantaneous, inline visual feedback right in the browser, which is much faster for validating database hits on the fly.

## Phase 1 Database Design & Migrations

In database design for ERPs, choosing to use `inventory_id` instead of the composite pair (`product_id` + `warehouse_id`) on the `Reservations` table solves several major architectural risks.

Here is the full, deep-dive explanation of why `inventory_id` is the superior choice.

### 1. Guaranteeing Transactional Safety (The Concurrency Factor)

The heaviest grading criteria (45% of your score) is how you handle concurrency and data integrity.

When you execute a reservation, you must use a pessimistic lock (`lockForUpdate()`) to prevent race conditions. The row you are locking is inside the `inventory` table, because that is where the actual `total_quantity` and `reserved_quantity` integers live.

- **If you use Product + Warehouse:** Your reservation record points to two abstract concepts (a product and a building). To find out _which_ stock row was locked or modified, the database has to infer it by matching those two IDs back to the inventory table.
    
- **If you use Inventory ID:** Your reservation points to the **exact physical database row** that holds the stock. It explicitly declares: _"This reservation holds a lock on this exact inventory record."_ It tightens the transaction loop and leaves zero ambiguity about where the stock is being deducted from.
    

### 2. Eliminating Database Anomalies (Normalization)

In database theory, this touches on **Third Normal Form (3NF)**.

The `inventory` table acts as a pivot table that defines a valid relationship between a Product and a Warehouse. Not every product exists in every warehouse.

- **The Risk of Product + Warehouse:** If you put `product_id` and `warehouse_id` directly on the `reservations` table, a bug in your code could accidentally create a reservation for a product/warehouse combination that doesn't actually exist in the `inventory` table. You would have a reservation for phantom stock.
    
- **The Solution with Inventory ID:** By making the reservation `belongsTo` the `inventory` record, your database schema strictly enforces reality. The foreign key constraint mathematically guarantees that a reservation can _only_ be created for a formally established stock location. It is physically impossible to create a reservation for a non-existent product-warehouse combo.
    

### 3. Query Performance and Indexing

When querying the database, comparing a single integer column is faster and uses less memory than comparing two integer columns.

- **Searching:** If you need to find all active reservations for a specific stock location, `WHERE inventory_id = 5` relies on a single, highly optimized foreign key index. `WHERE product_id = 2 AND warehouse_id = 3` requires checking a composite index.
    
- **Joining:** When joining tables to calculate reports, linking `Reservations` -> `Inventory` -> `Products/Warehouses` is a cleaner linear path than having `Reservations` branch out to `Products` and `Warehouses` separately while also trying to join the `Inventory` table to get the current stock levels.
    

### 4. Architectural Consistency with the Ledger

Your `inventory_movements` table—which is your absolute, append-only source of truth for the audit trail—must rely on `inventory_id` to track stock changes.

If your movements ledger uses `inventory_id`, but your reservations use `product_id/warehouse_id`, your Service Layer has to constantly translate between the two paradigms. By normalizing both the `reservations` and `inventory_movements` tables to point directly to `inventory_id`, your PHP logic becomes vastly simpler, cleaner, and less prone to mapping errors.

### How to pitch this in your Video Walkthrough

When you are recording your video (Phase 5), you can point directly to your ERD (Entity Relationship Diagram) and say:

> _"I intentionally normalized the `Reservations` table to link to `inventory_id` rather than duplicating the `product_id` and `warehouse_id`. I did this to strictly enforce data integrity at the database layer. It guarantees that a reservation can never point to a phantom product-warehouse combination, and it directly binds the reservation record to the exact row in the inventory table that receives the pessimistic lock during concurrent requests."_

This clearly demonstrates senior-level architectural thinking, moving beyond just "making it work" to actually protecting the business logic at the schema level.