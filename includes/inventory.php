<?php

/** @return list<array<string, mixed>> */
function list_products(mysqli $db): array
{
    return db_all($db, 'SELECT id, sku, name, price_cents, stock FROM products ORDER BY sku');
}

function adjust_stock(mysqli $db, int $userId, int $productId, int $delta, string $reason): void
{
    db_run($db, 'UPDATE products SET stock = stock + ? WHERE id = ?', [$delta, $productId]);
    db_run(
        $db,
        'INSERT INTO stock_adjustments (product_id, user_id, delta, reason) VALUES (?, ?, ?, ?)',
        [$productId, $userId, $delta, $reason]
    );
}
