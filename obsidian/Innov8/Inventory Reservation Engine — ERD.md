

```mermaid
erDiagram
    users {
        bigint id PK
        string name
        string email UK
        timestamp created_at
        timestamp updated_at
    }

    products {
        bigint id PK
        string name
        string sku UK
        text description "nullable"
        decimal price "10,2 — default 0.00"
        boolean is_active "default true"
        timestamp created_at
        timestamp updated_at
    }

    warehouses {
        bigint id PK
        string name
        string code UK
        string address "nullable"
        boolean is_active "default true"
        timestamp created_at
        timestamp updated_at
    }

    inventory {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        uint total_quantity "default 0"
        uint reserved_quantity "default 0"
        timestamp created_at
        timestamp updated_at
    }

    orders {
        bigint id PK
        bigint user_id FK "nullable — onDelete set null"
        string status "default pending"
        text notes "nullable"
        timestamp created_at
        timestamp updated_at
    }

    reservations {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        bigint order_id FK "nullable — onDelete set null"
        uint quantity
        string status "default active"
        timestamp expires_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    shipments {
        bigint id PK
        bigint order_id FK "onDelete cascade"
        string tracking_number "nullable"
        string carrier "nullable"
        string status "default pending"
        timestamp shipped_at "nullable"
        timestamp delivered_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    inventory_movements {
        bigint id PK
        bigint inventory_id FK "onDelete cascade"
        string movement_type
        int quantity "SIGNED — can be negative"
        string reference_type "nullable — polymorphic"
        bigint reference_id "nullable — polymorphic"
        text notes "nullable"
        timestamp created_at
        timestamp updated_at
    }

    reservation_history {
        bigint id PK
        bigint reservation_id FK "onDelete cascade"
        string old_status "nullable"
        string new_status
        string changed_by "nullable"
        text reason "nullable"
        timestamp changed_at
        timestamp created_at
        timestamp updated_at
    }

    products ||--o{ inventory : "has stock in"
    warehouses ||--o{ inventory : "stores"
    inventory ||--o{ inventory_movements : "logs changes to"
    inventory }o--o{ reservations : "claimed by"
    products ||--o{ reservations : "reserved for"
    warehouses ||--o{ reservations : "reserved from"
    orders ||--o{ reservations : "holds"
    orders ||--o{ shipments : "shipped via"
    reservations ||--o{ reservation_history : "state changes"
    users ||--o{ orders : "places"
```


### The Lifecycle Flow

```mermaid
flowchart LR
    A["Order Created\n(status: pending)"] --> B["Check Inventory\n(available = total - reserved)"]
    B --> C["Create Reservation\n(status: active)"]
    C --> D["Increment\nreserved_quantity"]
    D --> E["Log InventoryMovement\n(type: reserve)"]
    E --> F["Log ReservationHistory\n(new_status: active)"]
    F --> G{Ship or Cancel?}
    G -->|Ship| H["Create Shipment"]
    H --> I["Decrement total_quantity\n& reserved_quantity"]
    I --> J["Log InventoryMovement\n(type: ship)"]
    J --> K["ReservationHistory\n(new_status: fulfilled)"]
    G -->|Cancel| L["Release Reservation"]
    L --> M["Decrement\nreserved_quantity"]
    M --> N["Log InventoryMovement\n(type: release)"]
    N --> O["ReservationHistory\n(new_status: released)"]
```
