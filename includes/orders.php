<?php

/**
 * Places an order and takes its quantities out of stock. Either all of it happens or none of it does.
 *
 * @param array<int, int> $lines product id => quantity
 * @return array{order_id: int|null, error: string|null}
 */
function create_order(mysqli $db, int $userId, string $customerRef, array $lines): array
{
    // Every request locks products in the same order, so two orders cannot wait for each other.
    ksort($lines);

    $db->begin_transaction();
    try {
        $result = write_order($db, $userId, $customerRef, $lines);
        $result['error'] === null ? $db->commit() : $db->rollback();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    return $result;
}

/**
 * Must run inside a transaction: on an error the caller rolls back what was already written.
 *
 * @param array<int, int> $lines product id => quantity
 * @return array{order_id: int|null, error: string|null}
 */
function write_order(mysqli $db, int $userId, string $customerRef, array $lines): array
{
    db_run($db, 'INSERT INTO orders (user_id, customer_ref) VALUES (?, ?)', [$userId, $customerRef]);
    $orderId = (int) $db->insert_id;

    foreach ($lines as $productId => $quantity) {
        $product = db_one($db, 'SELECT name, stock, price_cents FROM products WHERE id = ? FOR UPDATE', [
            $productId,
        ]);
        if ($product === null) {
            return ['order_id' => null, 'error' => 'Unknown product.'];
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
