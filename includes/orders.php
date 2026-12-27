<?php

const MYSQL_DUPLICATE_ENTRY = 1062;
const MYSQL_DEADLOCK = 1213;

/**
 * Places an order and takes its quantities out of stock. Either all of it happens or none of it does.
 *
 * Calling it again with the same key returns the order that the first call created. The key is only used up
 * by an order that is stored: after a rejection the same form can be corrected and sent again.
 *
 * With $expectedPrices, the order is rejected if any price has changed since the caller saw it.
 *
 * @param array<int, int> $lines product id => quantity
 * @param array<int, int>|null $expectedPrices product id => unit price in cents
 * @return array{order_id: int|null, error: string|null}
 */
function create_order(
    mysqli $db,
    int $userId,
    string $customerRef,
    array $lines,
    string $attemptKey,
    ?array $expectedPrices = null
): array {
    // Every request locks products in the same order, so two orders cannot wait for each other.
    ksort($lines);
    $attemptHash = hash('sha256', json_encode([$customerRef, $lines], JSON_THROW_ON_ERROR));

    for ($try = 1;; $try++) {
        $db->begin_transaction();
        try {
            $result = write_order($db, $userId, $customerRef, $lines, $attemptKey, $attemptHash, $expectedPrices);
            $result['error'] === null ? $db->commit() : $db->rollback();

            return $result;
        } catch (Throwable $e) {
            $db->rollback();
            if ($e->getCode() === MYSQL_DUPLICATE_ENTRY) {
                return find_attempt($db, $userId, $attemptKey, $attemptHash);
            }
            // Several copies of a rejected attempt can deadlock on the unique key. The database undoes
            // the losers completely, so running them again is safe.
            if ($e->getCode() !== MYSQL_DEADLOCK || $try === 5) {
                throw $e;
            }
        }
    }
}

/** @return array{order_id: int|null, error: string|null} */
function find_attempt(mysqli $db, int $userId, string $attemptKey, string $attemptHash): array
{
    $order = db_one($db, 'SELECT id, attempt_hash FROM orders WHERE user_id = ? AND attempt_key = ?', [
        $userId,
        $attemptKey,
    ]);
    if ($order === null) {
        throw new RuntimeException('A duplicate order attempt was reported but not found.');
    }
    if ($order['attempt_hash'] !== $attemptHash) {
        return [
            'order_id' => null,
            'error' => "This form already placed order #{$order['id']}. Open a new form for a different order.",
        ];
    }

    return ['order_id' => (int) $order['id'], 'error' => null];
}

/**
 * Must run inside a transaction: on an error the caller rolls back what was already written.
 *
 * @param array<int, int> $lines product id => quantity
 * @param array<int, int>|null $expectedPrices product id => unit price in cents
 * @return array{order_id: int|null, error: string|null}
 */
function write_order(
    mysqli $db,
    int $userId,
    string $customerRef,
    array $lines,
    string $attemptKey,
    string $attemptHash,
    ?array $expectedPrices
): array {
    db_run($db, 'INSERT INTO orders (user_id, customer_ref, attempt_key, attempt_hash) VALUES (?, ?, ?, ?)', [
        $userId,
        $customerRef,
        $attemptKey,
        $attemptHash,
    ]);
    $orderId = (int) $db->insert_id;

    foreach ($lines as $productId => $quantity) {
        $product = db_one($db, 'SELECT name, stock, price_cents FROM products WHERE id = ? FOR UPDATE', [
            $productId,
        ]);
        if ($product === null) {
            return ['order_id' => null, 'error' => 'Unknown product.'];
        }
        if ($expectedPrices !== null && $product['price_cents'] !== ($expectedPrices[$productId] ?? null)) {
            return ['order_id' => null, 'error' => 'The price of ' . $product['name'] . ' has changed.'];
        }
        if ($product['stock'] < $quantity) {
            return ['order_id' => null, 'error' => 'Not enough stock for ' . $product['name'] . '.'];
        }
        db_run(
            $db,
            'INSERT INTO order_items (order_id, product_id, quantity, unit_price_cents) VALUES (?, ?, ?, ?)',
            [$orderId, $productId, $quantity, $product['price_cents']]
        );
        db_run($db, 'UPDATE products SET stock = stock - ? WHERE id = ?', [$quantity, $productId]);
    }

    return ['order_id' => $orderId, 'error' => null];
}

/** @return list<array<string, mixed>> */
function list_orders(mysqli $db): array
{
    return db_all($db, 'SELECT o.id, o.customer_ref, o.created_at, u.username,
            COALESCE(SUM(i.quantity * i.unit_price_cents), 0) AS total_cents
        FROM orders o
        JOIN users u ON u.id = o.user_id
        LEFT JOIN order_items i ON i.order_id = o.id
        GROUP BY o.id, o.customer_ref, o.created_at, u.username
        ORDER BY o.id DESC
        LIMIT 100');
}

/** @return array<string, mixed>|null */
function find_order(mysqli $db, int $orderId): ?array
{
    $order = db_one($db, 'SELECT o.*, u.username FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?', [
        $orderId,
    ]);
    if ($order === null) {
        return null;
    }
    $order['items'] = db_all($db, 'SELECT p.sku, p.name, i.quantity, i.unit_price_cents
        FROM order_items i JOIN products p ON p.id = i.product_id
        WHERE i.order_id = ? ORDER BY i.id', [$orderId]);

    return $order;
}

/**
 * Returns the key that identifies this order to the carrier, creating it the first time.
 * It is saved before the carrier is called, so later tries and simultaneous requests use the same one.
 */
function shipment_key(mysqli $db, int $orderId): string
{
    db_run($db, 'UPDATE orders SET shipment_key = ? WHERE id = ? AND shipment_key IS NULL', [
        bin2hex(random_bytes(16)),
        $orderId,
    ]);
    $order = db_one($db, 'SELECT shipment_key FROM orders WHERE id = ?', [$orderId]);

    return $order['shipment_key'] ?? throw new RuntimeException("Order $orderId has no shipment key.");
}
