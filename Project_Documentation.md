# Warehouse Inventory Engine - Project Documentation

## 1. Project Overview
The Warehouse Inventory Engine is a high-performance, full-stack web application designed to manage multi-warehouse inventory logic, handle live reservations, and dispatch asynchronous order shipments. It ensures atomic stock deductions, prevents race conditions using database-level locking, and features a fault-tolerant background queue system for order fulfillment.

## 2. Technology Stack

### Backend Infrastructure
- **Framework**: Laravel 11.x (PHP 8.4)
- **Database**: MySQL 8+
- **Authentication**: Laravel Sanctum (Stateful Cookie-based SPA Auth)
- **Queue System**: Laravel Database Queue Worker (for background processing)
- **Architecture Pattern**: Action-Service Pattern (Services orchestrate single-responsibility Action classes)

### Frontend & UI
- **Core Library**: React 19
- **Build Tool**: Vite
- **Routing**: React Router DOM (v7)
- **Styling framework**: Bootstrap 5.3 (Leveraging native `data-bs-theme` for seamless Dark Mode)
- **HTTP Client**: Axios (configured with CSRF token interceptors)

## 3. Core Features & Architecture

### 3.1. Authentication (Sanctum)
- The application uses Laravel Sanctum's SPA authentication.
- Rather than passing insecure Bearer tokens in local storage, the frontend relies on secure, HttpOnly, encrypted session cookies managed entirely by the browser.
- The `AuthController` handles Login, Registration, and Session destruction safely.

### 3.2. Inventory Intelligence Dashboard
- **React SPA**: The dashboard is a fully reactive Single Page Application (SPA).
- **Auto-Polling**: The dashboard uses a `useEffect` hook to poll the `/api/dashboard` endpoint every 5 seconds, ensuring that users see shipment status updates and inventory deductions in real-time.
- **KPI Metrics**: Dynamically calculates Total Products, Active Reservations, and Multi-warehouse Low Stock Alerts (triggering when any specific warehouse falls below 50 units for a product).
- **Dark Mode**: Features a persistent Dark/Light mode toggle that saves user preferences to `localStorage` and automatically updates Bootstrap 5's CSS variables.

### 3.3. Transactional Inventory & Reservations
- **Concurrency Protection**: Uses `lockForUpdate()` (pessimistic locking) during all stock deductions and shipment processing. This guarantees that if two users attempt to reserve or ship the exact same product simultaneously, the database will sequentially queue the requests to prevent negative stock.
- **Dynamic Quantity Allocation**: Users can dynamically reserve multiple units of stock from specific physical warehouses.

### 3.4. Asynchronous Shipping & Background Workers
- **Queue Worker Engine**: When a user clicks "Ship Order" or "Ship All", the UI instantly responds by inserting the order into a background database queue rather than making the user wait for a synchronous API response.
- **Mock Shipping Provider (Fault Tolerance Simulation)**: 
  - Integrated via a `ShippingProviderInterface` for easy swapping to FedEx/DHL in production.
  - The system is built to handle API failures. If the carrier API times out (`ShippingTimeoutException`), the queue worker uses exponential backoff (waiting 30s, 2m, 10m) to retry the shipment.
  - If it hits a hard failure (`PermanentShippingFailureException`), it marks the shipment as failed. 
  *(Note: For the final demo, the random mock failures were disabled to guarantee 100% throughput).*
- **Shipment Tracker**: A dedicated UI panel provides live tracking of all shipments as the background worker transitions them from `Pending` -> `Shipped`.

## 4. Database Schema Relationships
- **Product**: Has many `Inventories` (split by warehouse).
- **Warehouse**: Physical location holding stock.
- **Inventory**: Pivot-like table tracking `total_quantity` and `reserved_quantity` per Product/Warehouse.
- **Reservation**: Tracks active allocations for an Order before it ships.
- **Shipment**: Tracks the final dispatched package, carrier, and tracking number.
- **InventoryMovement**: An immutable ledger that logs every addition, reservation, or shipment for strict auditing.

## 5. Deployment / Local Setup Commands
If setting up in a fresh environment, run the following:

```bash
# 1. Install Dependencies
composer install
npm install

# 2. Database & Migrations
cp .env.example .env
php artisan key:generate
php artisan migrate --seed

# 3. Start Application Services (Requires 3 terminal tabs)
php artisan serve
php artisan queue:work
npm run dev
```
