### Option A: Pessimistic Locking (The Winner)

**How it works:** When a user requests stock, your code uses `lockForUpdate()` to physically lock that specific row in the `inventory` table. No other process can read or modify that row until your transaction commits. **Why it is the best practice here:** Reserving inventory is a multi-step process. You must:

1. Read the current stock.
    
2. Verify there is enough available.
    
3. Deduct the stock.
    
4. Insert a new record into `reservations`.
    
5. Insert a new record into your append-only `inventory_movements` ledger.
    

Pessimistic locking guarantees that all five steps happen in a perfectly insulated bubble. It makes race conditions and overselling physically impossible at the database engine level (InnoDB).

### Option B: Optimistic Locking (The Trap)

**How it works:** You don't lock the row. Instead, you check a `version` or `updated_at` column. When you try to save, if the version has changed since you read it, the database throws an error, and you have to retry the transaction. **Why it fails here:** In an inventory system, you often have "flash sale" scenarios where hundreds of webhook requests hit the same product simultaneously. With optimistic locking, 1 request succeeds and 99 fail and have to retry. Those 99 retry, 1 succeeds, 98 fail. This creates massive CPU overhead, skyrocketing failure rates, and complex retry loops. It is terrible for high-contention inventory stock.

### Option C: Atomic Operations (The Incomplete Solution)

**How it works:** You rely on a single, lightning-fast database query to do the math safely: `UPDATE inventory SET reserved_quantity = reserved_quantity + 5 WHERE total_quantity - reserved_quantity >= 5`. **Why it fails here:** Atomic operations are fantastic and completely immune to race conditions—**if** all you are doing is updating a single number. However, you are building an enterprise system that requires writing to an `inventory_movements` ledger. To write to the ledger, you need to know the exact stock levels _before_ and _after_ the update. An atomic update doesn't return that data safely to your application layer without running a second `SELECT` query, which reintroduces a race condition unless the row is locked.