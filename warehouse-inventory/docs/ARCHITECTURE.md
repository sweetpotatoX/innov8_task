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
| Framework | Laravel 11 (PHP 8.4) | Modern PHP framework with built-in ORM, migrations, queue, and testing support. |
| Database | MySQL 8.0 | ACID-compliant relational DB. Required for `SELECT ... FOR UPDATE` (pessimistic locking). |
| Cache & Queue | Redis | High-speed in-memory cache & queue broker for sub-millisecond response speeds. |
| Auth | Laravel Sanctum | Token/Session-based API authentication for stateful SPA. |
| Testing | Pest & PHPUnit | Expressive, Laravel-native testing framework. |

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

---

## 3. Inventory Modeling Strategy

- **Denormalized Stock Counters (Option A) + Movements for Audit**: Current stock is O(1) fast lookup on `inventory` table (`total_quantity`, `reserved_quantity`).
- **Computed Available Stock**: `available = total_quantity - reserved_quantity`, eliminating redundant column synchronization bugs.

---

## 4. Concurrency Handling & Deadlock Prevention

- **Pessimistic Locking (`lockForUpdate()`)**: MySQL row locks prevent race conditions when competing requests attempt to reserve the same inventory item.
- **Ascending Key Sorting (`orderBy('id')`)**: IDs are sorted prior to acquiring locks to eliminate circular wait deadlocks across multi-warehouse transactions.

---

## 5. Event-Driven Redis RAM Caching

- `GET /api/dashboard` is cached in Redis for `< 1ms` sub-millisecond response speeds.
- Stock actions (`ReserveInventoryAction`, `ReleaseReservationAction`, `TransferInventoryAction`, `ConfirmShipmentAction`, `WebhookController`) trigger `Cache::forget('dashboard.data')` for instant data freshness.

---

## 6. Testing Strategy & Execution

- **75 / 75 unit & feature tests (186 assertions)** pass in **4.53 seconds** inside native WSL2 Linux environment.
