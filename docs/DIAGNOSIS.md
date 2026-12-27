# Diagnosis

Cases 1 to 5 were reproduced against the baseline over HTTP, with a real MariaDB, before any application
code changed. "Observed" is copied from the failing test runs in [`docs/evidence`](evidence).

| Case | Symptom | Cause | Test |
| --- | --- | --- | --- |
| 1 | A rejected order still takes stock | Several writes, no transaction, unlocked read | `OrderAtomicityTest` |
| 2 | Resending a form creates a second order | Nothing identifies the attempt | `OrderRetryTest` |
| 3 | A clerk can change stock levels | The role is checked in the menu only | `StockPermissionTest` |
| 4 | Impossible values reach the database | `(int)` casts instead of validation | `InputValidationTest` |
| 5 | Failures show internals with status 200 | No exception handler | `ErrorHandlingTest` |
| 6 | A new order gets an old order's shipment | The order number was the carrier key | `FreightTest` |

## Case 1: orders are not atomic

`create_order()` inserts the order, then for each line reads the stock, compares it and updates it.
Each statement commits by itself.

**1a. Rejected order, then a corrected retry.** T-1 has 10 units and T-2 has 1.

1. A clerk orders 4 of T-1 and 2 of T-2. The page says there is not enough T-2.
2. The clerk changes T-2 to 1 and sends the order again. It is accepted.

| | Expected | Observed |
| --- | --- | --- |
| T-1 stock | 6 | 2 |
| Orders stored | 1 | 2 |

The first attempt had already taken 4 units of T-1 and stored an order before it reached T-2.

**1b. Two clerks, one unit left.** Both requests read `stock = 1`, both pass the check and both subtract.
Observed stock: -1. A race like this is hard to hit by chance, so the test creates it on purpose: it holds the
row lock on the product, waits until the database reports both requests as blocked, then releases them.

**1c. Database error on the second line.** The first line stays deducted. Observed stock: 6 instead of 10.

## Case 2: a retry is a new order

Send the same form twice (double click, reload after a timeout, "resend form?"). With 10 units and an order
for 3, the baseline ends with 4 units and two orders instead of 7 units and one order.

A transaction does not help here. Both attempts are complete, valid orders. The server needs a way to recognise
the second one as the same attempt.

## Case 3: authorization exists only in the menu

`index.php` shows the "Adjust" link to managers only. `stock_adjust.php` asks for a signed-in user and nothing
else. A clerk who posts to it with a delta of 500 moves the stock from 10 to 510.

The CSRF token does not prevent this. It proves that the request came from our pages, not that the person is
allowed to make it.

## Case 4: casts instead of validation

`(int)` never fails, it invents a number.

| Sent | Stored as | Effect |
| --- | --- | --- |
| Quantity `-5` | -5 | The order *adds* 5 units to stock |
| Quantity `2 boxes` | 2 | Accepted silently |
| Adjustment `ten` | 0 | An audit row that records nothing |
| Adjustment `-4` with 3 in stock | -4 | Stock becomes -1 |

## Case 5: failures leak and lie

PHP displays errors unless it is configured not to, and the official Docker image ships without a `php.ini`.
When a statement fails, the page prints the exception with file paths, and the response status is 200. Monitoring and
API clients would count it as a success.

## Case 6: carrier keys that repeat

This one was not planted. It came with the carrier integration and was found in review.

The integration used `order-1`, `order-2` and so on as its `Idempotency-Key`. Order numbers start again when the
database is rebuilt or restored, but the carrier remembers its keys. Book order 1, reset the database, book the new
order 1: the carrier sees a repeated key and returns the first shipment. The new order shows a tracking code that
belongs to somebody else, and nothing is sent for it.

A key has to identify one intention, not a row number.

## Not a defect, but worth knowing

The first version of the concurrency test never overlapped its requests, because the test client deleted a
cookie file that a pending request still needed. The harness now fails with "The requests never overlapped"
instead of passing or failing for the wrong reason.
