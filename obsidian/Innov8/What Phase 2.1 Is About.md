

You are creating the **skeleton** (not the full implementation) of an `InventoryService` class. This is the single service that will coordinate all inventory operations: reserving stock, releasing reservations, confirming shipments, etc. The goal right now is to **define the contract** — the method signatures, the parameters, and the return types — so that Phase 2.2–2.8 is just filling in the bodies.

---

## What You Need To Create

### File: `app/Services/InventoryService.php`

A service class with method stubs. Each method will be empty (or throw a "not implemented" exception) for now.

### File: `app/Exceptions/` (custom exceptions)

Your service needs to throw meaningful errors instead of generic ones. You need to decide which custom exceptions to create.

---

## The Decisions You Need To Make

### Decision 1: Service Class vs. Action Classes

You have two architectural options:

|Option|What it means|Pros|Cons|
|---|---|---|---|
|**A) Single Service Class**|One `InventoryService.php` with all methods|Simple, everything in one place, easy to inject|Can grow large over time|
|**B) Separate Action Classes**|One class per operation (`ReserveInventoryAction.php`, `ReleaseReservationAction.php`, etc.)|SRP (Single Responsibility), each file is small and focused|More files to manage, more boilerplate|

**Your plan already leans toward Option A** (`app/Services/InventoryService.php`). That's a pragmatic choice for this project size. I'd recommend sticking with it.

### Decision 2: Which Methods To Include

Your plan lists 5 methods. You need to decide which ones are **must-have** for your submission vs. **nice-to-have**:

|Method|Purpose|Must-have?|
|---|---|---|
|`reserveInventory($productId, $warehouseId, $quantity, $orderId)`|Lock stock for an order|✅ Yes — this is the core of the project|
|`releaseReservation($reservationId)`|Cancel/release a reservation, freeing stock|✅ Yes — inverse of reserve|
|`confirmShipment($shipmentId)`|Ship an order, decrement both `total` and `reserved`|✅ Yes — completes the lifecycle|
|`partialShipment($shipmentId, $quantityToShip)`|Ship only part of a reservation|⚠️ Optional — adds complexity|
|`transferInventory($productId, $fromWarehouseId, $toWarehouseId, $quantity)`|Move stock between warehouses|⚠️ Optional — adds complexity|

**My recommendation:** Start with the 3 must-haves. If you have time, add `partialShipment`. Skip `transferInventory` unless you specifically want it.

### Decision 3: Custom Exceptions

You need exceptions for error cases in your service. Options:

|Exception|When it's thrown|
|---|---|
|`InsufficientInventoryException`|Trying to reserve more stock than available|
|`InvalidReservationException`|Trying to release/modify a reservation that isn't `active`|
|`InvalidShipmentException`|Trying to confirm a shipment that isn't `pending`|
|`InventoryNotFoundException`|No inventory record exists for that product+warehouse pair|

You could also just use Laravel's built-in `ModelNotFoundException` (via `firstOrFail()`) instead of `InventoryNotFoundException`. That's a valid simplification.

### Decision 4: Should The Service Use an Interface?

|Option|What it means|
|---|---|
|**A) No Interface**|Just a concrete `InventoryService` class. Simpler.|
|**B) With Interface**|Create `app/Contracts/InventoryServiceInterface.php`, bind it in `AppServiceProvider`. More "enterprise", demonstrates SOLID knowledge.|

Option B is more impressive for a submission but adds overhead. Your plan doesn't mention it, so Option A is fine unless you want to show off dependency inversion.

### Decision 5: How To Inject / Use The Service

|Option|How you'd call it|
|---|---|
|**A) Direct instantiation**|`$service = new InventoryService();` — simplest|
|**B) Dependency injection**|Type-hint in controller/command constructors. Laravel resolves it automatically.|
|**C) Facade**|Create a Facade. Overkill for this project.|

**Option B** is the standard Laravel approach and what you should use.

---

## Concrete Steps To Complete 2.1

1. **Create `app/Exceptions/InsufficientInventoryException.php`** — extends `\RuntimeException`
2. **Create `app/Exceptions/InvalidReservationException.php`** — extends `\RuntimeException`
3. **Create `app/Exceptions/InvalidShipmentException.php`** — extends `\RuntimeException`
4. **Create `app/Services/InventoryService.php`** with these method stubs:
    - `reserveInventory(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation`
    - `releaseReservation(int $reservationId): void`
    - `confirmShipment(int $shipmentId): void`
    - (optionally) `partialShipment(int $shipmentId, int $quantityToShip): void`
    - (optionally) `transferInventory(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void`
5. **Write detailed docblocks** on each method explaining what it does, what exceptions it throws, and what side effects it has (creating movements, updating inventory, etc.)

---

## How To Verify 2.1 Is Done

Since this is just the skeleton, verification is straightforward:

- The file parses without syntax errors: `php artisan tinker --execute="new App\Services\InventoryService();"`
- The exceptions can be instantiated: `php artisan tinker --execute="new App\Exceptions\InsufficientInventoryException('test');"`
- The method signatures match what you want for Phase 2.3–2.5

---

**So — which decisions do you want to make before I scaffold the files?** Specifically:

1. Single service class or action classes?
2. Which optional methods (partial shipment? transfer?) do you want?
3. Do you want an interface (`InventoryServiceInterface`)?
4. Any additional exceptions you want beyond the three I listed?
   
# Phase 2.1: Service Layer Design

  

Action Classes pattern with an `InventoryServiceInterface`, custom exceptions, and dependency injection.

  

## Architecture Overview

  

```

app/

├── Contracts/

│   └── InventoryServiceInterface.php    ← The contract (5 methods)

├── Services/

│   └── InventoryService.php             ← Implements interface, delegates to Actions

├── Actions/

│   ├── ReserveInventoryAction.php       ← Single responsibility: reserve stock

│   ├── ReleaseReservationAction.php     ← Single responsibility: release reservation

│   ├── ConfirmShipmentAction.php        ← Single responsibility: confirm full shipment

│   ├── PartialShipmentAction.php        ← Single responsibility: partial ship

│   └── TransferInventoryAction.php      ← Single responsibility: warehouse transfer

├── Exceptions/

│   ├── InsufficientInventoryException.php

│   ├── InvalidReservationException.php

│   ├── InvalidShipmentException.php

│   └── InventoryNotFoundException.php

└── Providers/

    └── AppServiceProvider.php           ← Bind interface → concrete

```

  

> [!NOTE]

> The `InventoryService` acts as a **facade/orchestrator** — it implements the interface but delegates each operation to the corresponding Action class. This means controllers and commands only need to inject `InventoryServiceInterface`, while each Action class stays small and focused (SRP).

  

---

  

## Proposed Changes

  

### Custom Exceptions

  

#### [NEW] [InsufficientInventoryException.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Exceptions/InsufficientInventoryException.php)

Thrown when `available_quantity < requested quantity`. Extends `RuntimeException`.

  

#### [NEW] [InvalidReservationException.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Exceptions/InvalidReservationException.php)

Thrown when trying to release/modify a reservation that is not `active`. Extends `RuntimeException`.

  

#### [NEW] [InvalidShipmentException.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Exceptions/InvalidShipmentException.php)

Thrown when trying to confirm a shipment that is not `pending`. Extends `RuntimeException`.

  

#### [NEW] [InventoryNotFoundException.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Exceptions/InventoryNotFoundException.php)

Thrown when no inventory record exists for a given product+warehouse pair. Extends `RuntimeException`.

  

---

  

### Interface

  

#### [NEW] [InventoryServiceInterface.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Contracts/InventoryServiceInterface.php)

  

Defines the full public API with 5 methods:

  

```php

interface InventoryServiceInterface

{

    /**

     * Reserve inventory for an order.

     *

     * @throws InsufficientInventoryException  When available stock < quantity

     * @throws InventoryNotFoundException      When no inventory record exists

     */

    public function reserveInventory(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation;

  

    /**

     * Release an active reservation, freeing the reserved stock.

     *

     * @throws InvalidReservationException  When reservation is not active

     */

    public function releaseReservation(int $reservationId): void;

  

    /**

     * Confirm a full shipment — ships all active reservations on the order.

     *

     * @throws InvalidShipmentException  When shipment is not pending

     */

    public function confirmShipment(int $shipmentId): void;

  

    /**

     * Partially ship a reservation — ship only a portion of the reserved quantity.

     *

     * @throws InvalidReservationException      When reservation is not active

     * @throws InsufficientInventoryException   When quantityToShip > reservation quantity

     */

    public function partialShipment(int $reservationId, int $quantityToShip): void;

  

    /**

     * Transfer stock from one warehouse to another.

     *

     * @throws InsufficientInventoryException  When source warehouse doesn't have enough

     * @throws InventoryNotFoundException      When source/destination inventory missing

     */

    public function transferInventory(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void;

}

```

  

> [!IMPORTANT]

> **Signature change for `partialShipment`:** The original plan had `partialShipment(int $shipmentId, int $quantityToShip)`. I changed the first param to `int $reservationId` instead, because a partial shipment logically applies to a *specific reservation*, not to the entire shipment. A shipment can have multiple reservations (via the order), so you need to know *which* reservation you're partially shipping. Let me know if you disagree and want to keep `$shipmentId`.

  

---

  

### Action Classes

  

Each Action class has a single `execute()` method. Method bodies will be **stubs only** for now (Phase 2.3–2.6 fills them in).

  

#### [NEW] [ReserveInventoryAction.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Actions/ReserveInventoryAction.php)

```php

class ReserveInventoryAction

{

    public function execute(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation

    {

        // Phase 2.3: Lock inventory → check availability → create reservation

        //            → increment reserved_quantity → log movement

        throw new \RuntimeException('Not implemented yet.');

    }

}

```

  

#### [NEW] [ReleaseReservationAction.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Actions/ReleaseReservationAction.php)

```php

class ReleaseReservationAction

{

    public function execute(int $reservationId): void

    {

        // Phase 2.4: Find reservation → validate active → update status

        //            → decrement reserved_quantity → log movement

        throw new \RuntimeException('Not implemented yet.');

    }

}

```

  

#### [NEW] [ConfirmShipmentAction.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Actions/ConfirmShipmentAction.php)

```php

class ConfirmShipmentAction

{

    public function execute(int $shipmentId): void

    {

        // Phase 2.5: Find shipment → validate pending → for each active reservation:

        //            decrement total + reserved → mark fulfilled → log movement

        //            → update shipment status + shipped_at

        throw new \RuntimeException('Not implemented yet.');

    }

}

```

  

#### [NEW] [PartialShipmentAction.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Actions/PartialShipmentAction.php)

```php

class PartialShipmentAction

{

    public function execute(int $reservationId, int $quantityToShip): void

    {

        // Phase 2.6: Find reservation → validate active → validate qty

        //            → decrement total + reserved by qty → update reservation qty

        //            → if remaining = 0, mark fulfilled → log movement

        throw new \RuntimeException('Not implemented yet.');

    }

}

```

  

#### [NEW] [TransferInventoryAction.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Actions/TransferInventoryAction.php)

```php

class TransferInventoryAction

{

    public function execute(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void

    {

        // Phase 2.6: Lock source + dest inventory → validate source has enough

        //            → decrement source total → increment dest total

        //            → log 2 movements (outbound + inbound)

        throw new \RuntimeException('Not implemented yet.');

    }

}

```

  

---

  

### Orchestrating Service

  

#### [NEW] [InventoryService.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Services/InventoryService.php)

  

Implements `InventoryServiceInterface`. Receives all 5 Action classes via constructor injection and delegates each method call to the corresponding action.

  

```php

class InventoryService implements InventoryServiceInterface

{

    public function __construct(

        private ReserveInventoryAction $reserveAction,

        private ReleaseReservationAction $releaseAction,

        private ConfirmShipmentAction $confirmAction,

        private PartialShipmentAction $partialAction,

        private TransferInventoryAction $transferAction,

    ) {}

  

    public function reserveInventory(...): Reservation

    {

        return $this->reserveAction->execute(...);

    }

    // ... same pattern for all 5 methods

}

```

  

---

  

### Service Provider Binding

  

#### [MODIFY] [AppServiceProvider.php](file:///c:/Users/abdob/Downloads/odysseus/innov8/warehouse-inventory/app/Providers/AppServiceProvider.php)

  

Add interface-to-concrete binding in `register()`:

  

```php

public function register(): void

{

    $this->app->bind(

        \App\Contracts\InventoryServiceInterface::class,

        \App\Services\InventoryService::class

    );

}

```

  

---

  

## Verification Plan

  

### Automated

```bash

php artisan tinker --execute="app(App\Contracts\InventoryServiceInterface::class);"

```

Should resolve to an `InventoryService` instance (proves DI binding works).

  

### Manual

- Confirm all files parse without syntax errors

- Confirm each Action's `execute()` throws `RuntimeException('Not implemented yet.')` when called
  
  
  **Phase 2.1 is complete.** Here's a summary of everything that was created:

| Layer          | Files Created                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Exceptions** | ![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>InsufficientInventoryException, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>InvalidReservationException, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>InvalidShipmentException, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>InventoryNotFoundException                                                                                                                                                                                                                    |
| **Interface**  | ![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>InventoryServiceInterface — 5 methods with full docblocks                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| **Actions**    | ![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>ReserveInventoryAction, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>ReleaseReservationAction, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>ConfirmShipmentAction, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>PartialShipmentAction, <br><br>![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>TransferInventoryAction — all stubs ready for Phase 2.3–2.6 |
| **Service**    | ![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>InventoryService — implements interface, delegates to actions                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| **DI Binding** | ![](vscode-file://vscode-app/c:/Users/abdob/AppData/Local/Programs/Antigravity%20IDE/resources/app/extensions/theme-symbols/src/icons/files/document.svg)<br><br>AppServiceProvider — `InventoryServiceInterface → InventoryService`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |

**Verification results:**

- ✅ `app(InventoryServiceInterface::class)` resolves to `App\Services\InventoryService`
- ✅ All 4 custom exceptions instantiate without errors
  
   The `InventoryService` exists for one reason: **it's the glue between the Interface and the Actions.**

Here's the problem without it:

- You chose **an Interface** (`InventoryServiceInterface`) — so controllers/commands type-hint that interface, and Laravel resolves it via DI.
- You chose **Action Classes** — so each operation lives in its own file.

But an interface needs **one concrete class** that implements it. You can't bind an interface to 5 separate Action classes. Laravel needs to resolve `InventoryServiceInterface` to _a single object_. That object is `InventoryService`.

So the flow is:

Controller → type-hints InventoryServiceInterface

                ↓

        Laravel resolves → InventoryService (the only class implementing the interface)

                ↓

        InventoryService delegates → ReserveInventoryAction::execute()

                                   → ReleaseReservationAction::execute()

                                   → etc.

**Without the InventoryService**, you'd have two alternatives:

1. **Drop the Interface entirely** — controllers inject the Action classes directly (`ReserveInventoryAction $reserveAction`). This works but you lose the single unified contract and controllers need to know about multiple classes.
    
2. **Put all the logic in InventoryService itself** — no Action classes at all. This also works but the service file grows large (violates SRP).
    

The `InventoryService` is intentionally thin — it has zero logic, just delegation. Think of it as a **router** that maps the interface methods to the Action classes. The real business logic will all live inside the Actions when we implement Phase 2.3–2.6.

If you feel this adds unnecessary indirection and would prefer one of the alternatives above, I can refactor. But for a project submission, having Interface + Service + Actions demonstrates you understand SOLID principles (particularly the Single Responsibility Principle and Dependency Inversion Principle), which is exactly what the project plan says to show off.