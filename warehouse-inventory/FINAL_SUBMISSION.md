# Project Documentation & Final Submission

## Overview
This project implements a robust, highly concurrent Warehouse Inventory & Shipping System. It handles inventory reservations, background shipment processing with simulated network failures, and a modern, responsive Single Page Application (SPA) dashboard.

## Tech Stack Used

### Backend
* **Laravel 11**: The core PHP framework handling routing, business logic, queuing, and API responses.
* **PHP 8.2+**: Leveraging modern PHP features like typed properties and Enums.
* **MySQL**: Relational database used for persistent storage.
* **Pest / PHPUnit**: Used for our extensive automated test suite (75 passing tests covering concurrency, locking, and idempotency).

### Frontend
* **React 19**: The modern component-based UI library used for building the SPA dashboard.
* **Vite**: The lightning-fast build tool used to bundle the React frontend and inject it into Laravel's Blade views.
* **Bootstrap 5.3**: Used for responsive UI design. We specifically leveraged native semantic themes (`data-bs-theme="dark"`) for the built-in dark mode toggle.
* **Axios**: Used for all asynchronous API requests to the Laravel backend.
* **React Hot Toast**: Used for modern, sleek popup notifications that replaced native browser alerts.

---

## Features Implemented

### 1. Robust Concurrency & Locking
* Used **Pessimistic Locking (`lockForUpdate()`)** within database transactions to ensure that concurrent inventory reservations or shipment processing never result in oversold stock or duplicated actions.
* Idempotency checks were built into the Jobs and Controllers to safely ignore duplicate requests.

### 2. Background Queue Processing
* The `ProcessShipment` job runs in the background using Laravel Queues.
* It interfaces with a `MockShippingProvider` that simulates real-world carrier scenarios:
  * **Network Timeouts**: Uses actual `sleep(3)` and throws a `ShippingTimeoutException` which triggers exponential backoff retries.
  * **Permanent Failures**: Randomly throws `PermanentShippingFailureException` for invalid addresses.
  * **Delayed Success**: Simulates slow carrier APIs using `sleep(2)`.

### 3. Duplicate Delivery Webhooks (Idempotency)
* Created a dedicated Webhook endpoint (`/api/webhooks/shipping/delivery`) to handle carrier delivery confirmations.
* Tested against duplicate webhooks: if the same tracking number is sent twice, the system locks the row, detects the `delivered` status, and safely ignores the duplicate with a 200 OK response without crashing.

### 4. Modern React Dashboard (SPA)
* **Real-time Tracking**: The React dashboard automatically polls the backend every 5 seconds to provide live updates on shipment statuses as the background queue workers process them.
* **Dark Mode**: Integrated a sleek Dark Mode toggle that saves the user's preference in `localStorage` and dynamically updates the Bootstrap 5.3 theme.
* **Interactive UI**: Users can reserve stock, ship orders, and even trigger simulated duplicate webhooks directly from the UI with real-time feedback via `react-hot-toast`.

## How to Run

1. **Start the backend server:**
   ```bash
   php artisan serve
   ```
2. **Start the queue worker (to process shipments):**
   ```bash
   php artisan queue:work
   ```
3. **Run the automated test suite:**
   ```bash
   php artisan test
   ```
