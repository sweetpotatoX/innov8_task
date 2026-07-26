# Phase 1: Database Design & Migrations — Step-by-Step Guide

> [!IMPORTANT]
> You already have all 8 migration stub files created in `database/migrations/`. They're empty (just `id()` + `timestamps()`). Your job now is to **think through the domain**, then **fill each migration with real columns, indexes, and constraints**.

---

## Step 1 — Domain Analysis (pen & paper / Excalidraw)

Before you touch a single migration file, you need to **draw your ERD**. Open Excalidraw (or pen/paper) and draw these 8 boxes with their relationships.

### The Entities and What They Represent

| Entity                 | Real-world meaning                                                                         |
| ---------------------- | ------------------------------------------------------------------------------------------ |
| **Product**            | A catalog item (SKU) the business sells                                                    |
| **Warehouse**          | A physical storage location                                                                |
| **Inventory**          | The **junction** between Product and Warehouse — "how many of SKU X exist in Warehouse Y?" |
| **Order**              | A customer purchase request                                                                |
| **Reservation**        | A **claim** on inventory — "X units of SKU Y in Warehouse Z are earmarked for Order W"     |
| **Shipment**           | The physical act of shipping goods for an Order                                            |
| **InventoryMovement**  | An **audit log** entry: every time stock changes, why and how                              |
| **ReservationHistory** | A **state changelog** for a Reservation (active → released → expired, etc.)                |

### Why these entities exist

Think about what happens when a customer places an order:

1. **Order** is created (status: `pending`)
2. System checks **Inventory** for available stock (total − reserved)
3. System creates a **Reservation** to "hold" that stock → `reserved_quantity` on Inventory increments
4. An **InventoryMovement** is logged (type: `reserve`)
5. A **ReservationHistory** entry is created (status: `active`)
6. When order ships → **Shipment** is created, `total_quantity` and `reserved_quantity` both decrement
7. Another **InventoryMovement** is logged (type: `ship`)
8. **ReservationHistory** records the reservation moved to `fulfilled`

> [!TIP]
> **This lifecycle is the entire reason each table exists.** If you understand the flow above, the schema design becomes obvious.

---

## Step 2 — Draw the ERD

Here is exactly what you should draw. Each box is a table, and the lines between them are foreign keys:

```
┌───────────┐         ┌─────────────┐         ┌──────────────┐
│  Product   │────<────│  Inventory   │────>────│  Warehouse    │
│            │   1:M   │              │   M:1   │               │
└───────────┘         │  product_id  │         └──────────────┘
                      │  warehouse_id│
                      │  total_qty   │
                      │  reserved_qty│
                      └──────┬───────┘
                             │ 1:M
                             ▼
                      ┌──────────────┐
                      │ Reservation   │──────>─── Order (M:1, nullable)
                      │               │
                      │ product_id    │
                      │ warehouse_id  │
                      │ order_id (?)  │
                      │ quantity      │
                      │ status        │
                      │ expires_at    │
                      └──────┬───────┘
                             │ 1:M
                             ▼
                      ┌──────────────────┐
                      │ReservationHistory │
                      │ reservation_id    │
                      │ old_status        │
                      │ new_status        │
                      │ changed_by        │
                      └──────────────────┘

┌───────────┐
│   Order    │────<──── Shipment (1:M)
│            │
│ status     │
│ customer_id│
└───────────┘

┌─────────────────────┐
│  InventoryMovement   │
│  inventory_id        │
│  movement_type       │
│  quantity            │
│  reference_type      │  ← polymorphic: 'Reservation', 'Shipment', 'Adjustment'
│  reference_id        │
└─────────────────────┘
```

### What to draw on your ERD:
1. Draw each of the 8 boxes above
2. For each line, label it with the **cardinality** (1:M or M:1) and the **FK column name**
3. Highlight the **Inventory** table as the central hub — it's the junction between Product and Warehouse AND the table you'll `lockForUpdate()` on later

### Design decisions to note on your ERD:

> [!IMPORTANT]
> Write these decisions ON your ERD so you remember why later:

1. **Inventory is the single source of truth for stock levels** — not computed from movements. Movements are for audit only.
2. **`available = total_quantity - reserved_quantity`** — this formula drives the entire reservation system.
3. **Reservation points to `product_id` AND `warehouse_id` directly** (not just `inventory_id`). Why? Because if you only had `inventory_id`, you'd need a JOIN just to filter by product. Denormalizing these two FKs gives you faster queries. You could debate using `inventory_id` only — both are valid. Your plan already chose `product_id` + `warehouse_id`.
4. **InventoryMovement uses polymorphic references** (`reference_type` + `reference_id`) to link to Reservation, Shipment, or manual adjustments.
5. **No soft deletes** — for inventory correctness, you don't want ambiguity about whether a row "exists" or not.

**✅ Action:** Draw this ERD now. Take your time. Come back when done.

---

## Step 3 — Fill the Products Migration

Open [create_products_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215734_create_products_table.php) and add columns.

### What to type and why:

```php
Schema::create('products', function (Blueprint $table) {
    $table->id();                                    // auto-increment PK
    $table->string('name');                          // product name, required
    $table->string('sku')->unique();                 // Stock Keeping Unit — MUST be unique across entire system
    $table->text('description')->nullable();         // optional long text
    $table->decimal('price', 10, 2)->default(0.00);  // price with 2 decimal places, up to 99,999,999.99
    $table->boolean('is_active')->default(true);     // can soft-deactivate without deleting
    $table->timestamps();                            // created_at, updated_at
});
```

### Why each column:
| Column | Why |
|---|---|
| `name` | You need to display the product somewhere. Non-nullable because a product without a name is invalid data. |
| `sku` | The **business identifier**. Unique constraint prevents duplicate SKUs. This is what warehouse workers scan. |
| `description` | Nullable because it's supplementary info. `text` not `string` because descriptions can be long. |
| `price` | `decimal(10,2)` is the standard for money in MySQL. Never use `float` for money — floating point errors will cause accounting issues. |
| `is_active` | Instead of deleting products, you deactivate them. This preserves FK references from old orders. |

> [!CAUTION]
> **Do NOT add `quantity` to the products table.** Stock levels live in the `inventory` table (per-warehouse). A product doesn't "have" a quantity — a product "has a quantity **in a specific warehouse**."

**✅ Action:** Type the columns above into your migration. Save the file.

---

## Step 4 — Fill the Warehouses Migration

Open [create_warehouses_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215735_create_warehouses_table.php).

```php
Schema::create('warehouses', function (Blueprint $table) {
    $table->id();
    $table->string('name');                          // "Main Warehouse", "East Distribution Center"
    $table->string('code')->unique();                // short code: "WH-MAIN", "WH-EAST" — for APIs and labels
    $table->string('address')->nullable();           // physical location
    $table->boolean('is_active')->default(true);     // can deactivate without deleting
    $table->timestamps();
});
```

### Why:
- `code` is the unique business identifier (like `sku` for products). It keeps APIs clean: `/api/warehouses/WH-MAIN` is more readable than `/api/warehouses/3`.
- `address` is nullable because maybe you're just setting up a test warehouse.
- Same `is_active` pattern as products — never delete, deactivate.

**✅ Action:** Type these columns. Save.

---

## Step 5 — Fill the Inventory Migration (THE MOST IMPORTANT TABLE)

Open [create_inventory_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215736_create_inventory_table.php).

This is the **heart** of your system. Think carefully.

```php
Schema::create('inventory', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->onDelete('cascade');
    $table->foreignId('warehouse_id')->constrained()->onDelete('cascade');
    $table->unsignedInteger('total_quantity')->default(0);
    $table->unsignedInteger('reserved_quantity')->default(0);
    $table->timestamps();

    // A product can only have ONE inventory record per warehouse
    $table->unique(['product_id', 'warehouse_id']);
});
```

### Why each column:

| Column | Why |
|---|---|
| `product_id` FK | Links to which product this stock is for |
| `warehouse_id` FK | Links to which warehouse holds this stock |
| `total_quantity` | Total physical units on the shelf. `unsigned` because you can't have -5 units on a shelf. |
| `reserved_quantity` | How many of those units are "claimed" by active reservations. Also unsigned. |
| **unique composite** | `unique(['product_id', 'warehouse_id'])` — this is **critical**. It prevents creating two rows for "Product 1 in Warehouse 2". Without this, your data integrity breaks. |

### Why `onDelete('cascade')`?
If a product is deleted, all its inventory records should go too. Same for warehouses. In practice you'd use `is_active` instead of deleting, but the cascade is a safety net.

### The availability formula:
```
available = total_quantity - reserved_quantity
```
This is computed, not stored. **You do NOT add an `available_quantity` column** because:
- It would be a third number that can go out of sync
- `available` is always derivable from the other two
- Storing derived data violates normalization and creates bugs

> [!WARNING]
> This is the table you'll `lockForUpdate()` on during concurrent reservations. The unique composite index on `(product_id, warehouse_id)` will be the row-level lock target.

**✅ Action:** Type these columns. Pay special attention to the `unique()` constraint. Save.

---

## Step 6 — Fill the Orders Migration

Open [create_orders_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215738_create_orders_table.php).

```php
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
    $table->string('status')->default('pending');     // pending, reserved, processing, shipped, delivered, cancelled
    $table->text('notes')->nullable();
    $table->timestamps();

    $table->index('status');                           // you'll query "all pending orders" often
});
```

### Why:
- `user_id` is **nullable** with `onDelete('set null')` — if a user account is deleted, you still want the order history. You don't cascade-delete orders when a user leaves.
- `status` as `string` not `enum` — Laravel enums in MySQL are hard to migrate (you can't add new values without ALTER TABLE). String + PHP Enum is more flexible.
- **Index on `status`** — you'll frequently filter orders by status in dashboards and queries.

**✅ Action:** Type it. Save.

---

## Step 7 — Fill the Reservations Migration

Open [create_reservations_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215737_create_reservations_table.php).

> [!IMPORTANT]
> This migration MUST come after orders, products, and warehouses in execution order. Check that your migration filename timestamps are ordered correctly. Currently `_215737_` (reservations) runs BEFORE `_215738_` (orders). **You need to fix this** — either rename the file or make `order_id` not constrained initially and add the FK in a separate migration.
>
> **Simplest fix:** Rename the reservations file from `215737` to `215742` (or any number after orders).

```php
Schema::create('reservations', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->onDelete('cascade');
    $table->foreignId('warehouse_id')->constrained()->onDelete('cascade');
    $table->foreignId('order_id')->nullable()->constrained()->onDelete('set null');
    $table->unsignedInteger('quantity');
    $table->string('status')->default('active');      // active, released, expired, fulfilled
    $table->timestamp('expires_at')->nullable();      // optional TTL for auto-release
    $table->timestamps();

    // Index for common queries: "all active reservations for this product in this warehouse"
    $table->index(['product_id', 'warehouse_id', 'status']);
});
```

### Why each column:

| Column | Why |
|---|---|
| `product_id` + `warehouse_id` | Denormalized from inventory — faster queries without JOIN. You could use `inventory_id` instead, but your plan chose these two FKs. |
| `order_id` nullable | A reservation might exist before an order is finalized, or for pre-allocations. `set null` on delete so reservation audit trail survives order deletion. |
| `quantity` | How many units are reserved. Unsigned because negative reservations make no sense. |
| `status` | State machine: `active` → `fulfilled` (shipped) or `released` (cancelled) or `expired` (TTL hit). |
| `expires_at` | Allows time-limited reservations. A scheduled job can sweep expired reservations and release them. Nullable for reservations that don't expire. |
| **Composite index** | The most common query is "find all active reservations for product X in warehouse Y" — this index covers it perfectly. |

**✅ Action:** 
1. **First**, rename the migration file: change `215737` to `215742` (so it runs after orders)
2. Then type the schema above. Save.

---

## Step 8 — Fill the Shipments Migration

Open [create_shipments_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215739_create_shipments_table.php).

```php
Schema::create('shipments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->onDelete('cascade');
    $table->string('tracking_number')->nullable();
    $table->string('carrier')->nullable();            // "FedEx", "DHL", etc.
    $table->string('status')->default('pending');     // pending, shipped, in_transit, delivered, failed
    $table->timestamp('shipped_at')->nullable();
    $table->timestamp('delivered_at')->nullable();
    $table->timestamps();

    $table->index('status');
});
```

### Why:
- `order_id` with cascade — if order is deleted, shipment records go too. (But in practice you'd cancel orders, not delete them.)
- `tracking_number` and `carrier` nullable — they're populated once the shipment is actually dispatched.
- `shipped_at` / `delivered_at` — separate from `created_at`. A shipment record is created when planned, but `shipped_at` is when it actually leaves the warehouse.

**✅ Action:** Type it. Save.

---

## Step 9 — Fill the Inventory Movements Migration

Open [create_inventory_movements_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215740_create_inventory_movements_table.php).

```php
Schema::create('inventory_movements', function (Blueprint $table) {
    $table->id();
    $table->foreignId('inventory_id')->constrained('inventory')->onDelete('cascade');
    $table->string('movement_type');                  // reserve, release, ship, adjust, receive, transfer
    $table->integer('quantity');                       // SIGNED — can be negative for outbound movements
    $table->string('reference_type')->nullable();     // polymorphic: 'Reservation', 'Shipment', 'ManualAdjustment'
    $table->unsignedBigInteger('reference_id')->nullable();
    $table->text('notes')->nullable();                // "Manual stock correction by admin"
    $table->timestamps();

    $table->index(['inventory_id', 'movement_type']);
    $table->index(['reference_type', 'reference_id']);
});
```

### Why:

| Column | Why |
|---|---|
| `inventory_id` FK | Links to which inventory record (product+warehouse combo) was affected. `constrained('inventory')` because the table name isn't "inventories". |
| `movement_type` | Categorizes what happened. String, not enum, for flexibility. |
| `quantity` | **SIGNED integer** (not unsigned) — a `ship` movement is `-50`, a `receive` is `+50`. This lets you sum all movements to cross-check against `total_quantity`. |
| `reference_type` + `reference_id` | Poor man's polymorphic — tells you "this movement was caused by Reservation #42" or "Shipment #7". Both nullable for manual adjustments. |
| `notes` | Free text for manual adjustments — "Admin corrected count after physical audit". |
| **Two indexes** | First for "show me all movements for this inventory item filtered by type". Second for "find all movements linked to Reservation #42". |

> [!NOTE]
> **Why `quantity` is signed:** This is an audit log. You want to be able to `SELECT SUM(quantity) FROM inventory_movements WHERE inventory_id = ?` and verify it matches `total_quantity` in the inventory table. That only works if outbound movements are negative.

**✅ Action:** Type it. Save.

---

## Step 10 — Fill the Reservation History Migration

Open [create_reservation_history_table.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/database/migrations/2026_07_20_215741_create_reservation_history_table.php).

```php
Schema::create('reservation_history', function (Blueprint $table) {
    $table->id();
    $table->foreignId('reservation_id')->constrained()->onDelete('cascade');
    $table->string('old_status')->nullable();         // null for the first entry (creation)
    $table->string('new_status');
    $table->string('changed_by')->nullable();         // user ID or "system" for automated changes
    $table->text('reason')->nullable();               // "Expired after 24h", "Manually released by admin"
    $table->timestamp('changed_at');
    $table->timestamps();

    $table->index('reservation_id');
});
```

### Why:
- `old_status` nullable for the first history entry (when the reservation is created, there's no "old" status).
- `changed_by` as string not FK — because it could be "system" for automated expiry, or a user ID. Keeping it flexible.
- `reason` — critical for auditing. "Why did this reservation get released?"
- `changed_at` — explicit timestamp separate from `created_at` because you might backfill history entries.

**✅ Action:** Type it. Save.

---

## Step 11 — Review Migration Order

Before running migrations, verify the file order makes sense. **Foreign keys require the referenced table to exist first.**

The correct execution order must be:

```
1. users           (already exists)
2. products        ← no FKs to other custom tables
3. warehouses      ← no FKs to other custom tables
4. orders          ← FK to users
5. inventory       ← FK to products, warehouses
6. reservations    ← FK to products, warehouses, orders  ⚠️ RENAME FILE!
7. shipments       ← FK to orders
8. inventory_movements  ← FK to inventory
9. reservation_history  ← FK to reservations
```

> [!WARNING]
> **You must rename your reservations migration file** from `2026_07_20_215737_` to something after orders (`2026_07_20_215742_` works). Currently it runs BEFORE orders, which means the `order_id` FK will fail because the `orders` table doesn't exist yet.

**✅ Action:** 
1. Rename `2026_07_20_215737_create_reservations_table.php` → `2026_07_20_215742_create_reservations_table.php`
2. Verify the timestamp order matches the dependency chain above

---

## Step 12 — Run Migrations

Once all files are filled in and the order is correct:

```bash
cd warehouse-inventory
php artisan migrate
```

If you get errors:
- **"Table doesn't exist"** → migration order is wrong, check Step 11
- **"Duplicate column"** → you accidentally defined a column twice
- **"Syntax error"** → check for missing semicolons or unclosed closures

After success, verify with:
```bash
php artisan migrate:status
```

This shows you which migrations ran. All should show "Ran".

**✅ Action:** Run the migration. Fix any errors. Come back and tell me what happened.

---

## Step 13 — Verify Schema in MySQL

Connect to your MySQL database and verify the tables look right:

```bash
php artisan tinker
```

Then run:
```php
Schema::getColumnListing('inventory');
Schema::getColumnListing('reservations');
Schema::getColumnListing('inventory_movements');
```

Or use your MySQL client (HeidiSQL, phpMyAdmin, TablePlus) to visually inspect the tables.

**✅ Action:** Verify all tables exist with the correct columns.

---

## Summary Checklist

| Step | What to do | Status |
|---|---|---|
| 1 | Understand domain entities | ⬜ |
| 2 | Draw ERD on paper/Excalidraw | ⬜ |
| 3 | Fill products migration | ⬜ |
| 4 | Fill warehouses migration | ⬜ |
| 5 | Fill inventory migration (★ most important) | ⬜ |
| 6 | Fill orders migration | ⬜ |
| 7 | Fill reservations migration + rename file | ⬜ |
| 8 | Fill shipments migration | ⬜ |
| 9 | Fill inventory_movements migration | ⬜ |
| 10 | Fill reservation_history migration | ⬜ |
| 11 | Verify migration file order | ⬜ |
| 12 | Run `php artisan migrate` | ⬜ |
| 13 | Verify schema in MySQL | ⬜ |

---

> [!TIP]
> **Start with Step 1 and 2** (domain analysis + ERD). Don't jump to writing migrations until you understand the relationships. The ERD is your blueprint — migrations are just the implementation.
>
> Come back after each step (or a batch of steps) and I'll review what you did and catch any issues.


**What I did:** I created 8 Eloquent models (`Product`, `Warehouse`, `Inventory`, `Order`, `Shipment`, `Reservation`, `InventoryMovement`, and `ReservationHistory`). For each model, I defined the `$fillable` arrays, `$casts` for data types, and the necessary relationships (`belongsTo`, `hasMany`, `belongsToMany`).

**Why I did it:**

- **Models are the foundation:** Without models, Laravel cannot interact with the database tables we created in the migrations, and we cannot use Factories or Seeders.
- **Custom Table Names:** Laravel expects table names to be the pluralized version of the model name (e.g., `Inventories`, `ReservationHistories`). Because our migrations created tables named `inventory` and `reservation_history`, I explicitly defined `protected $table = '...';` in those models so Laravel knows where to look.
- **Computed Accessors:** In the `Inventory` model, I added an `availableQuantity` accessor (which calculates `total_quantity - reserved_quantity`). This makes it much easier to check how much stock is actually available when we build the reservation logic in Phase 2.
- **Data Casting:** I added `$casts` (like converting `price` to a decimal and `is_active` to a boolean) to ensure data is automatically formatted correctly when retrieved from the database, preventing subtle bugs later on.

### 2. Model Factories

**What I did:** I created 8 corresponding Factory classes. Inside each, I used Faker to generate realistic dummy data (e.g., random SKUs, warehouse names, and addresses). I also created specific "states" (like a `guest()` state for Orders, or a `shipped()` state for Shipments).

**Why I did it:**

- **Realistic Testing:** When building the inventory service, we need data that mimics real-world scenarios. Faker ensures we aren't just testing with "Test Product 1".
- **Factory States:** The states allow us to quickly spin up specific scenarios for testing. For example, calling `Shipment::factory()->shipped()->create()` will instantly generate a shipment that already has a tracking number, a carrier (like FedEx), and a `shipped_at` timestamp, saving us from writing that boilerplate repeatedly in our tests.
- **Automatic Relationships:** In the factories, defining `product_id => Product::factory()` ensures that if we create an inventory record without specifying a product, the factory will automatically generate a new product to satisfy the foreign key constraint.

### 3. Database Seeders

**What I did:** I created targeted seeders to populate the database with a logical, small-scale dataset.

- `ProductSeeder` creates 10 products.
- `WarehouseSeeder` creates 3 warehouses.
- `InventorySeeder` creates 30 records (1 for every product in every warehouse) with random stock quantities between 50 and 500.
- `OrderSeeder` creates 5 orders (3 for registered users, 2 for guests).
- `ReservationSeeder` creates 1–2 active reservations for the first 3 orders. **Crucially, it also increments the `reserved_quantity` on the related `Inventory` record.**
- `ShipmentSeeder` creates 2 shipments (1 pending, 1 shipped).

**Why I did it:**

- **Data Consistency:** The most complex decision was in the `ReservationSeeder`. When seeding a reservation, I explicitly wrote logic to find the matching inventory record, check if it had enough stock, create the reservation, and then _increment the inventory's `reserved_quantity`_. If I hadn't done this, our seeded database would be mathematically inconsistent (we'd have reservations, but the inventory table would still show `reserved_quantity = 0`).
- **Ready for Phase 2:** By having a fully populated, consistent database, you can now open `php artisan tinker` or your browser and immediately start querying relationships (e.g., `$order->reservations->first()->inventory->warehouse->name`). This eliminates the friction of manually creating data before you can write the actual business logic for reserving stock.

### 4. Database Verification

**What I did:** Finally, I ran `php artisan migrate:fresh --seed` to wipe the database and rebuild it from scratch using our new seeders. I then ran a series of verification queries using Tinker to ensure the counts matched our expectations.

**Why I did it:**

- To prove that all the foreign key constraints in your migrations are correct and that the models and seeders work together perfectly without throwing SQL errors.