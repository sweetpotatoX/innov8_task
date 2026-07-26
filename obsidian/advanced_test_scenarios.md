# Advanced Inventory Reservation Test Scenarios & Implementation Guide

As requested, I have analyzed the domain, searched the web for industry-standard edge cases in e-commerce inventory systems, and decomposed them into actionable test scenarios. Below is a structured test plan followed by automation implementation strategies.

## 1. Test Scenarios Table

| Scenario ID | Description | Input Data | Expected Result | Test Type |
| :--- | :--- | :--- | :--- | :--- |
| **INV-NEG-001** | **Zero or Negative Quantity Request:** Attempt to reserve inventory using a quantity of `0` or `-5`. | `quantity: -5`, `product_id: 1` | System throws a validation error (HTTP 422) or `InvalidArgumentException`. No reservation is created. | Negative |
| **INV-NEG-002** | **Over-Quantity Request:** Attempt to reserve more stock than is currently available (ATS). | `quantity: 5000`, `available_stock: 50` | System throws `InsufficientInventoryException`. Transaction rolls back; no stock is deducted. | Negative / Boundary |
| **INV-EDG-001** | **Simultaneous Purchase & Expiration Race Condition:** A user attempts to confirm checkout at the exact millisecond the `inventory:expire-reservations` job attempts to release the reservation. | `reservation_status: active -> expired` | The pessimistic lock (`lockForUpdate`) serializes access. If expiration wins, checkout fails (Reservation Expired). If checkout wins, expiration skips (Status = Fulfilled). | Edge Case |
| **INV-EDG-002** | **Database Transaction Rollback on API Timeout:** Simulate an external payment gateway timeout *after* inventory is reserved but *before* the order completes. | Mocked Payment Service throwing `TimeoutException` | The DB transaction catches the exception and automatically rolls back. The reservation is destroyed, and stock remains available. | Edge Case |
| **INV-STR-001** | **Flash Sale / High Concurrency Contention:** 1,000 concurrent requests attempting to reserve the last 100 units of a single SKU. | 1,000 concurrent HTTP POST requests to reserve `quantity: 1`. | Exactly 100 reservations succeed. 900 requests fail with `InsufficientInventoryException` or `Lock Wait Timeout`. | Stress / Load |
| **INV-STR-002** | **Queue Saturation & Worker Recovery:** Flood the queue with 10,000 `ProcessShipment` jobs while bringing queue workers offline, then bringing them back online. | 10k pending shipment IDs in DB | Workers successfully process the backlog without dropping jobs or double-shipping (idempotency check passes). | Stress / Reliability |

---

## 2. Automation Implementation Strategies

As an SDET, here is how you can implement these scenarios within our current Laravel/Pest framework and modern load-testing tools.

### A. Implementing Negative & Boundary Tests (Pest PHP)
Negative scenarios for invalid inputs and over-quantity bounds can be automated directly in our `tests/Feature/` directory using Pest.

```php
// tests/Feature/ReserveBoundaryTest.php

it('fails to reserve zero or negative quantities', function () {
    $action = app(\App\Actions\ReserveInventoryAction::class);
    
    // Attempting to pass negative quantity
    expect(fn() => $action->execute(1, 1, -5, 1))
        ->toThrow(\InvalidArgumentException::class);
});

it('rolls back completely when reserving more than available stock', function () {
    // Setup 50 available stock
    $inventory = Inventory::factory()->create(['total_quantity' => 50, 'reserved_quantity' => 0]);
    
    $action = app(\App\Actions\ReserveInventoryAction::class);
    
    // Input Data: Request 5000
    expect(fn() => $action->execute($inventory->product_id, $inventory->warehouse_id, 5000, 1))
        ->toThrow(\App\Exceptions\InsufficientInventoryException::class);
        
    // Verify State: Stock was not deducted
    $inventory->refresh();
    expect($inventory->reserved_quantity)->toBe(0);
});
```

### B. Implementing Edge Case Tests (Mocking Timeouts)
To test `INV-EDG-002` (Process failure mid-transaction), we can use Mockery to simulate a timeout thrown by a downstream dependency right in the middle of our business logic.

```php
// tests/Feature/CheckoutFailureTest.php

it('rolls back inventory reservation if payment gateway times out', function () {
    $paymentGateway = Mockery::mock(PaymentGatewayInterface::class);
    $paymentGateway->shouldReceive('charge')
        ->once()
        ->andThrow(new \Exception('Gateway Timeout'));
        
    $this->app->instance(PaymentGatewayInterface::class, $paymentGateway);
    
    // Trigger the checkout controller endpoint
    $response = $this->postJson('/api/checkout', [
        'product_id' => 1,
        'quantity' => 2
    ]);
    
    $response->assertStatus(503); // Service Unavailable
    
    // Assert DB rolled back and no reservation exists
    $this->assertDatabaseCount('reservations', 0);
});
```

### C. Implementing Stress & Load Tests (K6 or JMeter)
For `INV-STR-001` (Flash Sale Simulation), PHP feature tests are insufficient because they run synchronously. To test real database contention, we must use a load testing tool like **k6** (JavaScript-based) to hammer the live (or staging) endpoint.

**K6 Automation Script (`flash_sale_test.js`):**
```javascript
import http from 'k6/http';
import { check } from 'k6';

export const options = {
  scenarios: {
    flash_sale: {
      executor: 'constant-arrival-rate',
      rate: 500, // 500 requests per second
      timeUnit: '1s',
      duration: '30s',
      preAllocatedVUs: 100, // Concurrent virtual users
      maxVUs: 1000,
    },
  },
};

export default function () {
  const payload = JSON.stringify({
    product_id: 1, // The highly contested SKU
    warehouse_id: 1,
    quantity: 1,
    order_id: Math.floor(Math.random() * 100000)
  });

  const params = {
    headers: { 'Content-Type': 'application/json' },
  };

  const res = http.post('http://localhost:8000/api/reserve', payload, params);

  // We expect a mix of 201 (Created) and 422/409 (Insufficient Stock / Lock Timeout)
  check(res, {
    'status is 201 or 400+': (r) => r.status === 201 || r.status >= 400,
  });
}
```
*How to run:* `k6 run flash_sale_test.js` and monitor MySQL lock wait timeouts in the Laravel `laravel.log`.
